<?php

namespace Database\Seeders;

use App\Models\SiteSection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HomePageSectionsSeeder extends Seeder
{
    public function run(): void
    {
        $stepsContent = [
            'eyebrow' => 'ЛЕСНО И БЪРЗО',
            'heading' => 'Как работи?',
            'description' => 'Три лесни стъпки, за да представиш бизнеса си по модерен начин.',
            'items' => [
                ['title' => 'Избери дигитално решение', 'desc' => 'Избери QR меню, система за Google отзиви или дигитална визитка според нуждите на бизнеса.', 'icon' => 'mouse'],
                ['title' => 'Ние подготвяме всичко', 'desc' => 'Настройваме профила, съдържанието и QR/NFC достъпа. Получаваш готово решение за използване.', 'icon' => 'qr'],
                ['title' => 'Клиентите сканират и използват', 'desc' => 'С телефон отварят менюто, оставят отзив или запазват контактите ти — без допълнително приложение.', 'icon' => 'smartphone'],
            ],
            'button_text' => 'НАУЧИ ПОВЕЧЕ',
            'button_url' => '/how-it-works',
            'visual' => [
                'label' => 'NFC CARDS',
                'heading' => "Твоят бизнес.\nНа един клик.",
                'subtitle' => 'Меню • Отзиви • Визитка',
                'menu_label' => 'Digital Menu',
                'review_label' => 'Digital Review',
                'card_label' => 'Digital Card',
                'card_title' => 'NFC Cards',
                'card_subtitle' => 'Smart business',
            ],
        ];

        $benefitsContent = [
            'eyebrow' => 'Защо да избереш нас?',
            'heading' => 'Предимства',
            'heading_accent' => 'за твоя бизнес',
            'description' => 'Модерни QR и NFC решения, с които клиентите откриват информацията по-лесно, а ти управляваш присъствието на бизнеса си по-удобно.',
            'items' => [
                ['title' => 'Бърз достъп', 'description' => 'Клиентите отварят информацията чрез QR код или NFC докосване.', 'icon' => 'qr'],
                ['title' => 'Лесно управление', 'description' => 'Поддържай менюто и информацията актуални от удобен панел.', 'icon' => 'mouse'],
                ['title' => 'По-добро представяне', 'description' => 'Професионален дигитален облик за ресторанти и бизнеси.', 'icon' => 'smartphone'],
                ['title' => 'Без приложение', 'description' => 'Достъп директно през браузъра на телефона.', 'icon' => 'check'],
            ],
        ];

        $contactContent = [
            'eyebrow' => 'Запитване · Помощ с настройката · Индивидуална оферта',
            'heading' => 'Имаш нужда от',
            'heading_highlight' => 'QR / NFC визитка, ревю система',
            'heading_suffix' => 'или QR меню?',
            'description' => 'Остави ни имейл, телефон и кратко описание на бизнеса ти. Ще ти помогнем да избереш правилната комбинация и да я настроим вместо теб.',
            'bullets' => [
                'Подготовка и дизайн на QR / NFC визитки, ревю система или QR меню.',
                'Настройка на режимите на картите и целевите страници (Standard, Direct, Jumplink, Connect).',
                'Индивидуална оферта според броя локации, карти и продукти.',
            ],
            'email' => 'info@nfcards.bg',
            'form_heading' => 'Изпрати запитване',
            'name_label' => 'Име и фамилия',
            'name_placeholder' => 'Напр. Иван Петров',
            'email_label' => 'Имейл',
            'email_placeholder' => 'name@company.com',
            'phone_label' => 'Телефон',
            'phone_placeholder' => '+359…',
            'business_label' => 'Вид бизнес',
            'business_placeholder' => 'Избери вид бизнес…',
            'message_label' => 'Какво искаш да направим?',
            'message_placeholder' => 'Кратко опиши дали ти трябва QR/NFC визитка, ревю система, QR меню или комбинация, и за колко локации/хора…',
            'submit_text' => 'Изпрати запитване',
            'disclaimer' => 'Изпращайки формата, се съгласяваш да се свържем с теб по имейл или телефон във връзка с услугите на NFC Cards.',
        ];

        $faqContent = [
            'eyebrow' => 'ПОЛЕЗНА ИНФОРМАЦИЯ',
            'heading' => 'Често задавани',
            'heading_accent' => 'въпроси',
            'description' => 'Всичко важно за',
            'description_highlight' => 'NFC Cards, дигиталните визитки, QR менютата и системата за клиентски отзиви.',
            'items' => [
                ['id' => 'l-0', 'column' => 'left', 'question' => 'Има ли скрити такси?', 'answer' => 'Не! Картата се заплаща еднократно и може да се ползва неограничено.'],
                ['id' => 'l-1', 'column' => 'left', 'question' => 'Колко време отнема доставката?', 'answer' => "Доставката се извършва до 3 работни дни. Ако поръчате визитки с индивидуален дизайн, доставката може да отнеме до 10 работни дни.\n\nАко имате по-кратък срок, моля свържете се с нас, за да потвърдим дали може да изпълним поръчката."],
                ['id' => 'l-2', 'column' => 'left', 'question' => 'Мога ли сам да променям менюто и цените?', 'answer' => 'Да. Можеш да редактираш ястия, цени, описания и снимки по всяко време от админ панела.'],
                ['id' => 'r-0', 'column' => 'right', 'question' => 'Мога ли да променям информацията си?', 'answer' => "След като първоначално попълните профила си, можете по всяко време да влезете и да го редактирате.\nПромените ще бъдат отразени веднага."],
                ['id' => 'r-1', 'column' => 'right', 'question' => 'Сигурна ли е информацията ми?', 'answer' => "Картата работи само в рамките на няколко сантиметра от съвместимо устройство и може само да споделя, вместо да извлича информация.\n\nНа нея не се съхранява финансова информация. Всички предоставени от вас контактни данни обикновено ги има на хартиените визитки."],
                ['id' => 'r-2', 'column' => 'right', 'question' => 'Трябва ли приложение, за да работи QR менюто?', 'answer' => 'Не. QR менюто се отваря директно в браузъра на телефона – без инсталации и без приложения.'],
            ],
        ];

        $finalCtaContent = [
            'eyebrow' => 'NFC CARDS',
            'heading' => 'Готов ли си да развиеш',
            'heading_accent' => 'бизнеса си?',
            'description' => 'Дигитално меню, повече клиентски отзиви или модерна NFC визитка — избери правилното решение за твоя бизнес.',
            'button_text' => 'ПОИСКАЙ ОФЕРТА',
            'button_url' => '/contact',
        ];

        $sections = [
            ['key' => 'hero', 'title' => 'Видео банер', 'type' => 'hero', 'position' => 0, 'content' => [], 'settings' => [], 'is_active' => true],
            ['key' => 'nfc_demo', 'title' => 'NFC демонстрация', 'type' => 'nfc_demo', 'position' => 1, 'content' => [], 'settings' => [], 'is_active' => true],
            ['key' => 'highlights', 'title' => 'Акценти', 'type' => 'cards', 'position' => 2, 'content' => [], 'settings' => [], 'is_active' => true],
            ['key' => 'clients', 'title' => 'Нашите клиенти', 'type' => 'clients', 'position' => 3, 'content' => [], 'settings' => [], 'is_active' => true],
            ['key' => 'solutions', 'title' => 'Нашите решения', 'type' => 'solutions', 'position' => 4, 'content' => [], 'settings' => [], 'is_active' => true],
            ['key' => 'featured_products', 'title' => 'Избрани продукти', 'type' => 'products', 'position' => 5, 'content' => [], 'settings' => [], 'is_active' => true],
            ['key' => 'home_catalog', 'title' => 'Каталог', 'type' => 'products', 'position' => 6, 'content' => [], 'settings' => [], 'is_active' => true],
            ['key' => 'steps', 'title' => 'Как работи', 'type' => 'steps', 'position' => 7, 'content' => $stepsContent, 'settings' => [], 'is_active' => true],
            ['key' => 'benefits', 'title' => 'Предимства', 'type' => 'benefits', 'position' => 8, 'content' => $benefitsContent, 'settings' => [], 'is_active' => true],
            ['key' => 'contact', 'title' => 'Контакти', 'type' => 'contact', 'position' => 9, 'content' => $contactContent, 'settings' => [], 'is_active' => true],
            ['key' => 'faq', 'title' => 'Въпроси и отговори', 'type' => 'faq', 'position' => 10, 'content' => $faqContent, 'settings' => [], 'is_active' => true],
            ['key' => 'final_cta', 'title' => 'Финален призив', 'type' => 'cta', 'position' => 11, 'content' => $finalCtaContent, 'settings' => [], 'is_active' => true],
        ];

        DB::transaction(function () use ($sections, $stepsContent, $benefitsContent, $contactContent, $faqContent, $finalCtaContent) {
            foreach ($sections as $section) {
                $existing = SiteSection::withTrashed()
                    ->where('key', $section['key'])
                    ->first();

                if ($existing) {
                    if (!$existing->trashed() && empty($existing->content)) {
                        $initialContent = match ($section['key']) {
                            'steps' => $stepsContent,
                            'benefits' => $benefitsContent,
                            'contact' => $contactContent,
                            'faq' => $faqContent,
                            'final_cta' => $finalCtaContent,
                            default => null,
                        };

                        if ($initialContent !== null) {
                            $existing->content = $initialContent;
                            $existing->save();
                        }
                    }

                    continue;
                }

                SiteSection::create($section);
            }
        });
    }
}
