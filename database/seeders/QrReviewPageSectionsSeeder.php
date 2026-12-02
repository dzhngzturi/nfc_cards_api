<?php

namespace Database\Seeders;

use App\Models\SiteSection;
use Illuminate\Database\Seeder;

class QrReviewPageSectionsSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            ['review_hero', 'Начален банер', 'hero', ['eyebrow' => 'NFC + QR GOOGLE REVIEWS', 'heading_line1' => 'Повече отзиви.', 'heading_line2' => 'Повече доверие.', 'description' => 'Превърни всяко посещение във възможност за обратна връзка. С NFC табелка или QR код клиентите стигат до Google отзивите ти за секунди.', 'button_text' => 'Разгледай продуктите', 'button_url' => '#review-showcase', 'secondary_button_text' => 'Как работи', 'secondary_button_url' => '#how-it-works', 'image_url' => '/reviews/reviews-hero.webp']],
            ['review_strip', 'Технологии', 'cards', ['item1' => 'NFC технология', 'item2' => 'QR код за всеки телефон', 'item3' => 'Без допълнителен софтуер']],
            ['review_demo', 'Демонстрация', 'text_image', ['preview_label' => 'ПРЕГЛЕД НА ПРОЦЕСА', 'preview_heading' => 'Как беше при нас?', 'preview_description' => 'Сподели мнението си за посещението.', 'eyebrow' => 'МАЛЪК ПРОДУКТ. ГОЛЯМО УДОБСТВО.', 'heading_line1' => 'Направи оставянето на отзив', 'heading_accent' => 'естествена част', 'heading_line2' => 'от посещението.', 'description' => 'Без клиентът да търси бизнеса ти в Google. Постави NFC продукта на видно място и улесни достъпа до страницата за оценка.']],
            ['review_benefits', 'Предимства', 'benefits', ['eyebrow' => 'ПРЕДИМСТВА', 'heading_line1' => 'Едно просто решение.', 'heading_line2' => 'Много възможности.', 'items' => [['title' => 'Едно докосване', 'text' => 'Клиентът доближава телефона до NFC табелката и отваря страницата за отзиви.'], ['title' => 'Или един QR скан', 'text' => 'Удобна алтернатива за всеки телефон — без инсталиране на приложение.'], ['title' => 'Автентични мнения', 'text' => 'Даваш възможност на всеки клиент доброволно да сподели истинското си впечатление.']]]],
            ['review_steps', 'Как работи', 'steps', ['eyebrow' => 'КАК РАБОТИ', 'heading_line1' => 'Три стъпки.', 'heading_line2' => 'Толкова е лесно.', 'description' => 'От избора на продукт до първото сканиране — процесът е лесен за теб и твоите клиенти.', 'items' => [['n' => '01', 'title' => 'Избираш продукт', 'text' => 'Избери NFC табелка или карта, подходяща за твоя обект.'], ['n' => '02', 'title' => 'Свързваме профила', 'text' => 'Настройваме връзката към страницата за отзиви на твоя бизнес.'], ['n' => '03', 'title' => 'Поставяш и използваш', 'text' => 'Клиентите сканират или докосват, за да оставят мнение.']]]],
            ['review_trust', 'Защо отзивите са важни', 'text_image', ['eyebrow' => 'ЗАЩО ОТЗИВИТЕ СА ВАЖНИ', 'heading_line1' => 'Доверието започва с', 'heading_line2' => 'истински мнения.', 'description' => 'Отзивите помагат на новите клиенти да се ориентират, а на теб — да разбираш по-добре техните очаквания. NFC продуктът просто улеснява достъпа до мястото, където могат да оставят оценка.']],
            ['review_gallery', 'Продуктова галерия', 'gallery', ['eyebrow' => 'ПРОДУКТОВА ГАЛЕРИЯ', 'heading_line1' => 'Една стойка.', 'heading_line2' => 'Различни възможности.', 'description' => 'Три решения за повече обратна връзка и по-лесен достъп до социалните ти профили.', 'items' => [['src' => '/reviews/reviews-google-tripadvisor.webp', 'slug' => 'google-tripadvisor', 'name' => 'Google & TripAdvisor', 'type' => 'Отзиви', 'desc' => 'Насочи клиентите към страницата за оценка на бизнеса.'], ['src' => '/reviews/reviews-instagram.webp', 'slug' => 'instagram', 'name' => 'Instagram', 'type' => 'Социални мрежи', 'desc' => 'Улесни посещението на Instagram профила ти.'], ['src' => '/reviews/reviews-facebook.webp', 'slug' => 'facebook', 'name' => 'Facebook', 'type' => 'Социални мрежи', 'desc' => 'Дай директен достъп до Facebook страницата си.']]]],
            ['review_cta', 'Финален призив', 'cta', ['eyebrow' => 'ГОТОВ ЛИ СИ?', 'heading' => 'Помогни на клиентите си да споделят мнението си.', 'description' => 'Избери NFC или QR продукт и направи достъпа до отзивите по-лесен.', 'button_text' => 'Виж продуктите', 'button_url' => '#review-showcase']]
        ];
        foreach ($sections as $position => [$key, $title, $type, $content]) {
            SiteSection::firstOrCreate(
                ['key' => $key, 'page_key' => 'google-reviews'],
                [
                    'title' => $title,
                    'type' => $type,
                    'content' => $content,
                    'settings' => [],
                    'position' => $position,
                    'is_active' => true
                ]
            );
        }
    }
}
