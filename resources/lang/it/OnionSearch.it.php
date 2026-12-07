<?php
declare(strict_types=1);

/**
 * Ricerca onion — locale it.
 *
 * Caricato da OnionSearchController tramite load('OnionSearch').
 * Le chiavi rispecchiano 1:1 la controparte en (check_lang_parity.php).
 */
return [
    'onionsearch.heading'      => 'Ricerca onion',
    'onionsearch.intro'        => 'Cerca tra le pagine .onion indicizzate. I link ai risultati si aprono solo in un browser compatibile con Tor. Per tenere un solo tipo di sito, sceglilo in Tipo, oppure aggiungi cat:forum (o market, wiki, mail, search, blog, chat) alla ricerca.',
    'onionsearch.query_label'  => 'Termini di ricerca',
    'onionsearch.submit'       => 'Cerca',
    'onionsearch.no_results'   => 'Nessun risultato trovato.',
    'onionsearch.unavailable'  => 'Il motore di ricerca non è al momento disponibile. Riprova più tardi.',
    'onionsearch.result_count' => 'Circa {count} pagina/e trovata/e',
    'onionsearch.mirrors_one'  => 'Anche a 1 altro indirizzo',
    'onionsearch.mirrors_many' => 'Anche ad altri {count} indirizzi',
    // Mirror sets: what an address is to the site's own /mirrors.txt.
    'onionsearch.listed' => 'nella lista dei mirror del sito',
    'onionsearch.clone_of' => 'Copia {site} ma non è nella lista dei mirror di quel sito: forse un clone di phishing. Controlla l\'indirizzo prima di accedere o pagare.',
    'onionsearch.clones_one' => '1 copia a un indirizzo che il sito non elenca (possibile phishing)',
    'onionsearch.clones_many' => '{count} copie a indirizzi che il sito non elenca (possibile phishing)',
    'onionsearch.tab_clone' => 'Possibile clone',
    'onionsearch.prev'         => 'Precedente',
    'onionsearch.next'         => 'Successivo',
    'onionsearch.tab' => 'Onion',
    'onionsearch.cat_label' => 'Tipo',
    'onionsearch.cat_any' => 'Qualsiasi',
    'onionsearch.cat.forum' => 'Forum',
    'onionsearch.cat.market' => 'Mercato',
    'onionsearch.cat.wiki' => 'Wiki',
    'onionsearch.cat.mail' => 'Posta',
    'onionsearch.cat.search' => 'Motore di ricerca o elenco',
    'onionsearch.cat.blog' => 'Blog',
    'onionsearch.cat.chat' => 'Chat',
];
