<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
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
}
