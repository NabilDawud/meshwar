<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Tests\TestCase;

class ArabicLocaleTest extends TestCase
{
    public function test_app_locale_is_arabic(): void
    {
        $this->assertSame('ar', config('app.locale'));
        $this->assertSame('ar', app()->getLocale());
    }

    public function test_validation_messages_use_arabic_attribute_names(): void
    {
        $validator = Validator::make([], ['phone' => ['required']]);

        $this->assertSame('حقل رقم الهاتف مطلوب.', $validator->errors()->first('phone'));
    }

    public function test_auth_password_and_pagination_messages_are_arabic(): void
    {
        $this->assertSame('بيانات الدخول هذه لا تطابق سجلاتنا.', trans('auth.failed'));
        $this->assertSame(
            'لا يمكننا العثور على مستخدم بهذا البريد الإلكتروني.',
            trans('passwords.user')
        );
        $this->assertSame('التالي &raquo;', trans('pagination.next'));
    }

    public function test_relative_time_is_arabic(): void
    {
        $relativeTime = now()->subMinutes(5)->diffForHumans();

        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $relativeTime);
        $this->assertStringNotContainsString('minutes ago', $relativeTime);
    }

    public function test_error_pages_render_as_rtl_arabic(): void
    {
        foreach ([403, 404, 419, 429, 500, 503] as $code) {
            $html = view("errors.{$code}")->render();

            $this->assertStringContainsString('<html lang="ar" dir="rtl">', $html);
            $this->assertStringContainsString((string) $code, $html);
            $this->assertStringContainsString('العودة إلى الصفحة الرئيسية', $html);
        }

        $this->assertStringContainsString(
            'الصفحة غير موجودة',
            view('errors.404')->render()
        );
    }

    public function test_every_field_the_app_checks_has_an_arabic_name(): void
    {
        $names = trans('validation.attributes');

        $missing = array_diff($this->checkedFields(), array_keys($names));

        $this->assertSame([], array_values($missing), 'Add these fields to "attributes" in lang/ar/validation.php');
        $this->assertSame([], array_filter($names, fn (string $name): bool => ! preg_match('/\p{Arabic}/u', $name)));
    }

    public function test_message_about_a_stop_inside_a_route_names_the_field_in_arabic(): void
    {
        $validator = Validator::make(['stops' => [['name' => '']]], ['stops.*.name' => ['required']]);

        $this->assertSame('حقل اسم المحطة مطلوب.', $validator->errors()->first());
    }

    public function test_failure_on_the_server_answers_in_arabic(): void
    {
        config(['app.debug' => false]);
        Route::get('api/broken', fn () => throw new RuntimeException('secret details'));

        $response = $this->get('/api/broken');

        $response->assertInternalServerError()->assertExactJson([
            'ok' => false,
            'message' => 'حدث خطأ في مشوار. حاول مرة أخرى بعد قليل.',
        ]);
    }

    /**
     * The names between the brackets of every validate([...]) in the controllers
     *
     * @return list<string>
     */
    private function checkedFields(): array
    {
        $fields = [];

        foreach (File::allFiles(app_path('Http')) as $file) {
            preg_match_all('/->validate\((\[(?:[^\[\]]|(?1))*\])/', $file->getContents(), $rules);
            preg_match_all("/^\s+'([a-z_.*]+)'\s*=>/m", implode("\n", $rules[1]), $names);
            $fields = [...$fields, ...$names[1]];
        }

        $this->assertContains('travel_date', $fields);

        return array_values(array_unique($fields));
    }
}
