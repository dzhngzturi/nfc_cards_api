<?php

return [

    'temporary_uploads' => [
        'ttl_hours' => 24,
        'consumed_ttl_hours' => 2,
    ],

    'images' => [

        'max_pixels' => 20000000,

        'presets' => [

            'avatar' => [
                'max_width' => 512,
                'max_height' => 512,
                'quality' => 85,
            ],

            'cover' => [
                'max_width' => 1920,
                'max_height' => 1920,
                'quality' => 85,
            ],

            'category' => [
                'max_width' => 1200,
                'max_height' => 1200,
                'quality' => 85,
            ],

            'product' => [
                'max_width' => 1600,
                'max_height' => 1600,
                'quality' => 85,
            ],

            'site' => [
                'max_width' => 1920,
                'max_height' => 1920,
                'quality' => 85,
            ],

            'temporary' => [
                'max_width' => 1920,
                'max_height' => 1920,
                'quality' => 85,
            ],

        ],

    ],

];
