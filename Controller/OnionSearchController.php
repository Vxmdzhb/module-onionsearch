<?php
declare(strict_types=1);

namespace AstrX\OnionSearch\Controller;

use AstrX\Template\ContextScope;
use AstrX\Auth\Gate;
use AstrX\Http\Request;
use AstrX\I18n\Translator;
use AstrX\OnionSearch\OnionSearchClient;
use AstrX\Result\DiagnosticsCollector;
use AstrX\Result\Result;
use AstrX\Routing\UrlGenerator;
use AstrX\Template\TemplateVars;
use AstrX\Kernel\AbstractController;
use AstrX\Page\PagePermission;
use AstrX\Search\SearchSections;

/**
 * Onion search — a no-JavaScript GET form that bridges to the standalone,
 * localhost-only onioncrawler engine over its JSON API. This is a SEPARATE page
 * from the internal site search (SiteSearchController) and the clear-web search
 * (WebSearchController); the three are intentionally NOT merged.
 *
 * The page is seeded with file_name 'onion_search' so the reflection router
 * resolves it to THIS class (str_replace('_','',ucwords('onion_search','_')) .
 * 'Controller'); its URL slug is WORDING_ONIONSEARCH ('onionsearch'). All HTTP,
 * JSON parsing and sanitisation happen in OnionSearchClient; this controller
 * only translates, shapes the view model and gates access. Public: gated by
 * page.view (granted to guests), exactly like the internal search.
 *
 * Every result field arrives from OnionSearchClient already stripped of markup
 * and is rendered through plain `{{ }}` (escaped) in onion_search.html — never
 * `{{&}}` — so crawled, untrusted .onion content has zero XSS surface on the
 * AstrX side.
 */
final class OnionSearchController extends AbstractController
{
    public function __construct(
        DiagnosticsCollector                    $collector,
        private readonly TemplateVars $ctx,
        private readonly Request                $request,
        private readonly Gate                   $gate,
        private readonly Translator             $t,
        private readonly UrlGenerator           $urlGen,
        private readonly OnionSearchClient      $client,
        private readonly SearchSections $sections,
    ) {
        parent::__construct($collector);
    }

    /** @return Result<mixed> */
    public function handle(): Result
    {
        // Admin → Search can switch this section off.
        if (!$this->sections->isOn('onion')) {
            return $this->notFound();
        }
        $this->t->load('OnionSearch');

        if ($this->gate->cannot(PagePermission::VIEW)) {
            return $this->notFound();
        }

        $q    = self::queryStr($this->request, 'q');
        $cat  = OnionSearchClient::splitCategory('', self::queryStr($this->request, 'cat'))[1];
        $page = max(1, self::queryInt($this->request, 'pn', self::queryInt($this->request, 'page', 1)));

        $slug       = $this->t->t('WORDING_ONIONSEARCH');
        $formAction = $this->urlGen->toPage($slug);

        $searched    = $q !== '';
        $unavailable = false;
        $results     = [];
        $total       = 0;
        $hasPrev     = false;
        $hasNext     = false;
        $prevUrl     = '';
        $nextUrl     = '';

        if ($searched) {
            $resp = $this->client->search($q, $page, $cat);
            if ($resp['ok']) {
                $total    = $resp['total'];
                $page     = $resp['page'];
                $pageSize = $resp['page_size'];
                foreach ($resp['results'] as $r) {
                    $results[] = [
                        // Fall back to the URL as the link text when the crawl
                        // captured no <title>. Both are already sanitised.
                        'title'   => $r['title'] !== '' ? $r['title'] : $r['url'],
                        'url'     => $r['url'],
                        'href'    => $r['href'],
                        'category' => $r['category'] !== '' ? $this->t->t('onionsearch.cat.' . $r['category']) : '',
                        'host'    => $r['host'],
                        'snippet' => $r['snippet'],
                        'mirrors' => $r['mirrors'],
                        'has_mirrors' => $r['mirrors'] !== [],
                        'mirrors_label' => $this->t->t(
                            count($r['mirrors']) === 1 ? 'onionsearch.mirrors_one' : 'onionsearch.mirrors_many',
                            ['count' => count($r['mirrors'])],
                        ),
                        // What the address is to the site's own mirror list.
                        'is_listed' => in_array($r['status'], ['primary', 'mirror'], true),
                        'listed_label' => $this->t->t('onionsearch.listed'),
                        'is_clone' => $r['status'] === 'clone',
                        'clone_label' => $this->t->t('onionsearch.clone_of', ['site' => $r['mirror_of'] !== '' ? $r['mirror_of'] : $r['host']]),
                        'clones' => $r['clones'],
                        'has_clones' => $r['clones'] !== [],
                        'clones_label' => $this->t->t(
                            count($r['clones']) === 1 ? 'onionsearch.clones_one' : 'onionsearch.clones_many',
                            ['count' => count($r['clones'])],
                        ),
                    ];
                }
                if ($page > 1) {
                    $hasPrev = true;
                    $prevUrl = $this->urlGen->toPage($slug, array_filter(['q' => $q, 'cat' => $cat, 'pn' => $page - 1]));
                }
                // The engine says whether a next page has results; the total
                // counts every address of a grouped page, so working it out
                // from the total would offer empty pages. Older engines don't
                // say, and the total is all there is.
                $more = $resp['more'] ?? ($page < max(1, intdiv($total + $pageSize - 1, $pageSize)));
                if ($more) {
                    $hasNext = true;
                    $nextUrl = $this->urlGen->toPage($slug, array_filter(['q' => $q, 'cat' => $cat, 'pn' => $page + 1]));
                }
            } else {
                $unavailable = true;
            }
        }

        // Data values are SHARED: safe to render in the HTML AND to expose to an
        // API caller should the operator later flip page.api_enabled on. The
        // key is 'onion_results', NOT 'results' — DefaultTemplateContext reserves
        // 'results' for the diagnostic message list and clobbers it in finalise().
        $this->ctx->set('form_action', $formAction);
        $this->ctx->setShared('query',               $q);
        $this->ctx->setShared('category_filter',     $cat);
        $kinds = [];
        foreach (OnionSearchClient::CATEGORIES as $k) {
            $kinds[] = ['value' => $k, 'label' => $this->t->t('onionsearch.cat.' . $k), 'selected' => $k === $cat];
        }
        $this->ctx->set('categories', $kinds);
        $this->ctx->setShared('searched',            $searched);
        $this->ctx->setShared('backend_unavailable', $unavailable);
        $this->ctx->setShared('onion_results',       $results);
        $this->ctx->setShared('has_results',         $results !== []);
        $this->ctx->setShared('result_count',        $this->t->t('onionsearch.result_count', ['count' => $total]));
        $this->ctx->setShared('page_num',            $page);

        $this->ctx->set('has_prev', $hasPrev);
        $this->ctx->set('prev_url', $prevUrl);
        $this->ctx->set('has_next', $hasNext);
        $this->ctx->set('next_url', $nextUrl);

        $this->setLabels();

        return $this->ok();
    }

    private function setLabels(): void
    {
        foreach ([
            'lbl_heading'     => 'onionsearch.heading',
            'lbl_intro'       => 'onionsearch.intro',
            'lbl_query'       => 'onionsearch.query_label',
            'lbl_submit'      => 'onionsearch.submit',
            'lbl_cat'         => 'onionsearch.cat_label',
            'lbl_cat_any'     => 'onionsearch.cat_any',
            'lbl_no_results'  => 'onionsearch.no_results',
            'lbl_unavailable' => 'onionsearch.unavailable',
            'lbl_prev'        => 'onionsearch.prev',
            'lbl_next'        => 'onionsearch.next',
        ] as $ctxKey => $tKey) {
            $this->ctx->set($ctxKey, $this->t->t($tKey), ContextScope::SHARED);
        }
    }
}
