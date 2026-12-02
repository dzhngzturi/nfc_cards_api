<?php

namespace Database\Seeders;

use App\Models\SiteSection;
use Illuminate\Database\Seeder;

class QrMenuPageSectionsSeeder extends Seeder
{
    public function run(): void
    {
        // Keys and content fields match src/public/QrMenuPage.tsx.
        $sections = [
            ['qr_menu_hero', 'Начален банер', 'hero', [
                'eyebrow' => 'NFC Cards / Дигитално меню',
                'heading_line1' => 'Менюто ти.',
                'heading_line2' => 'На ново ниво.',
                'description' => 'Превърни обикновеното меню в модерно дигитално преживяване. Гостите сканират QR кода, а ти управляваш категории, снимки, цени и езици от един удобен панел.',
                'button_text' => 'Поискай оферта',
                'button_url' => '#qr-menu-contact',
                'secondary_button_text' => 'Разгледай предимствата',
                'secondary_button_url' => '#menu-benefits',
                'badges' => ['Без приложение', 'Лесна редакция', 'Многоезично меню'],
            ]],
            ['qr_menu_demo', 'Демонстрация на менюто', 'video', [
                'heading' => 'Демонстрация на дигитално меню',
            ]],
            ['qr_menu_benefits', 'Предимства', 'benefits', [
                'eyebrow' => 'ПРЕДИМСТВА',
                'heading' => 'По-добро преживяване за гостите. По-лесна работа за теб.',
                'items' => [
                    ['title' => 'Промени за секунди', 'text' => 'Редактирай цени, описания и предложения без нов печат.'],
                    ['title' => 'На повече езици', 'text' => 'Посрещай гости от различни държави с удобно многоезично меню.'],
                    ['title' => 'Без приложение', 'text' => 'Гостът сканира QR кода и менюто се отваря в браузъра.'],
                    ['title' => 'Пълен контрол', 'text' => 'Управлявай категории, ястия и снимки от собствен админ панел.'],
                ],
            ]],
            ['qr_menu_admin', 'Административен панел', 'text_image', [
                'heading' => 'Управление на менюто',
            ]],
            ['qr_menu_steps', 'Как работи', 'steps', [
                'eyebrow' => 'КАК РАБОТИ',
                'heading' => 'Три лесни стъпки',
                'items' => [
                    ['n' => '01', 't' => 'Създаваме менюто', 'd' => 'Подреждаме категориите, продуктите и визията за твоя ресторант.'],
                    ['n' => '02', 't' => 'Поставяш QR кода', 'd' => 'Гостите сканират от масата и разглеждат менюто директно.'],
                    ['n' => '03', 't' => 'Управляваш свободно', 'd' => 'Актуализираш съдържанието през панела, когато пожелаеш.'],
                ],
            ]],
            ['qr_menu_cta', 'Финален призив', 'cta', [
                'eyebrow' => 'ТВОЕТО МЕНЮ, ТВОЯТ КОНТРОЛ',
                'heading_line1' => 'По-малко печат.',
                'heading_line2' => 'Повече възможности.',
                'description' => 'Представи ястията си по модерен начин, актуализирай менюто самостоятелно и предложи удобно преживяване на всеки гост.',
                'button_text' => 'Поискай индивидуална оферта',
                'button_url' => '#qr-menu-contact',
                'items' => [
                    ['n' => '01', 'title' => 'Сканиране', 'text' => 'QR кодът отваря менюто в браузъра.'],
                    ['n' => '02', 'title' => 'Управление', 'text' => 'Редактираш продукти и цени през панела.'],
                    ['n' => '03', 'title' => 'Представяне', 'text' => 'Снимки, описания, алергени и езици.'],
                ],
            ]],
            ['qr_menu_contact', 'Контактна форма', 'contact', [
                'heading' => 'Свържи се с нас',
            ]],
        ];

        foreach ($sections as $position => [$key, $title, $type, $content]) {
            SiteSection::firstOrCreate(
                ['page_key' => 'qr-menu', 'key' => $key],
                [
                    'title' => $title,
                    'type' => $type,
                    'content' => $content,
                    'settings' => [],
                    'position' => $position,
                    'is_active' => true,
                ]
            );
        }
    }
}
