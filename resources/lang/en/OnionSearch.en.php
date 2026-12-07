<?php
declare(strict_types=1);

/**
 * Onion search — en locale.
 *
 * Loaded by OnionSearchController via load('OnionSearch').
 * Keys mirror the it counterpart 1:1 (check_lang_parity.php).
 */
return [
    'onionsearch.heading'      => 'Onion search',
    'onionsearch.intro'        => 'Search the indexed .onion crawl. Result links only open in a Tor-capable browser. To keep one kind of site, pick it under Kind, or add cat:forum (or market, wiki, mail, search, blog, chat) to the query.',
    'onionsearch.query_label'  => 'Search terms',
    'onionsearch.submit'       => 'Search',
    'onionsearch.no_results'   => 'No results found.',
    'onionsearch.unavailable'  => 'The search backend is currently unavailable. Please try again later.',
    'onionsearch.result_count' => 'About {count} matching page(s)',
    // The same page found under other .onion addresses, grouped under it.
    'onionsearch.mirrors_one'  => 'Also at 1 other address',
    'onionsearch.mirrors_many' => 'Also at {count} other addresses',
    // Mirror sets: what an address is to the site's own /mirrors.txt.
    'onionsearch.listed' => 'on the site\'s own mirror list',
    'onionsearch.clone_of' => 'Copies {site} but is not on that site\'s own mirror list: possibly a phishing clone. Check the address before you log in or pay.',
    'onionsearch.clones_one' => '1 copy at an address the site does not list (possible phishing)',
    'onionsearch.clones_many' => '{count} copies at addresses the site does not list (possible phishing)',
    'onionsearch.tab_clone' => 'Possible clone',
    'onionsearch.prev'         => 'Previous',
    'onionsearch.next'         => 'Next',
    'onionsearch.tab' => 'Onion',
    'onionsearch.cat_label' => 'Kind',
    'onionsearch.cat_any' => 'Any',
    'onionsearch.cat.forum' => 'Forum',
    'onionsearch.cat.market' => 'Market',
    'onionsearch.cat.wiki' => 'Wiki',
    'onionsearch.cat.mail' => 'Mail',
    'onionsearch.cat.search' => 'Search engine or directory',
    'onionsearch.cat.blog' => 'Blog',
    'onionsearch.cat.chat' => 'Chat',
];
