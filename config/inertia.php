<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Paginas de Inertia
    |--------------------------------------------------------------------------
    |
    | El default del paquete busca las paginas en `resources/js/pages`
    | (minuscula). Este proyecto las tiene en `resources/js/Pages`, como
    | manda la convencion de Laravel, y el filesystem de Linux es case
    | sensitive: el finder no las encuentra y `assertInertia(...)->component()`
    | falla con "Inertia page component file [X] does not exist".
    |
    | OJO: el merge de Laravel con el config del paquete es shallow (mergea
    | el primer nivel), asi que este archivo REEMPLAZA el sub-array `pages`
    | completo. Por eso hay que declarar las tres claves, no solo `paths`.
    |
    */

    'pages' => [

        'ensure_pages_exist' => false,

        'paths' => [
            resource_path('js/Pages'),
        ],

        'extensions' => [
            'js',
            'jsx',
            'svelte',
            'ts',
            'tsx',
            'vue',
        ],

    ],

];
