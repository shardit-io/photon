<?php

namespace Init\Parties\Listing\Database\Seeders;

class CategorySeederDataProvider
{
    public static function getData(): array
    {
        return [
            [
                'data' => [
                    'name' => 'Детские сады',
                    'description' => 'Все категории детских садов',
                    'sort' => 1,
                ],
                'children' => [
                    [
                        'data' => [
                            'name' => 'Частные детские сады',
                            'description' => 'Частные дошкольные учреждения',
                        ],
                    ],
                    [
                        'data' => [
                            'name' => 'Государственные детские сады',
                        ],
                    ],
                    [
                        'data' => [
                            'name' => 'Монтессори-сады',
                        ],
                        'children' => [
                            [
                                'data' => [
                                    'name' => 'Для малышей',
                                ],
                            ],
                            [
                                'data' => [
                                    'name' => 'Для дошкольников',
                                    'description' => 'Программы для детей 4–6 лет',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'data' => [
                    'name' => 'Образование',
                ],
                'children' => [
                    [
                        'data' => [
                            'name' => 'Школы и гимназии',
                        ],
                    ],
                    [
                        'data' => [
                            'name' => 'Развивающие центры',
                        ],
                    ],
                    [
                        'data' => [
                            'name' => 'Языковые школы',
                        ],
                    ],
                ],
            ],
        ];
    }
}
