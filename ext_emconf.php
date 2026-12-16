<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'MiniFill',
    'description' => 'Fetches missing files of local storages from one remote domain, configured in the extension configuration',
    'category' => 'misc',
    'author' => 'Sven Juergens',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.3.99',
        ],
    ],
];
