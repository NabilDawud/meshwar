<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    #[TestWith(['0599123456', '0599123456'])]
    #[TestWith(['599123456', '0599123456'])]
    #[TestWith(['970599123456', '0599123456'])]
    #[TestWith(['+970569123456', '0569123456'])]
    #[TestWith(['+972599123456', '0599123456'])]
    public function test_every_way_to_write_a_number_is_saved_in_one_format(string $typed, string $saved): void
    {
        $newcomer = User::factory()->create(['role' => null, 'phone' => null]);
        $rider = $this->createRider();

        $this->actingAs($newcomer)->post('/auth/role-choice', ['role' => 'rider', 'phone' => $typed])->assertSessionHasNoErrors();
        $this->actingAs($rider)->postJson('/profile', ['name' => 'سارة الراكبة', 'phone' => $typed])->assertOk()->assertJsonPath('user.phone', $saved);

        $this->assertSame([$saved, $saved], [$newcomer->fresh()->phone, $rider->fresh()->phone]);
    }

    public function test_writing_the_same_number_in_another_way_does_not_count_as_a_change(): void
    {
        $rider = $this->createRider(['phone' => '0599123456']);

        foreach (['+970599123456', '599123456', '970599123456', '0599123456', '+972599123456'] as $typed) {
            $answers[] = $this->actingAs($rider)->postJson('/profile', ['name' => 'سارة الراكبة', 'phone' => $typed])->status();
        }

        $this->assertSame([200, 200, 200, 200, 200], $answers);
    }

    public function test_saved_numbers_are_converted_and_nothing_else_changes(): void
    {
        $rider = $this->createRider();
        $write = fn (?string $phone) => DB::table('users')->insertGetId(['name' => 'x', 'email' => uniqid().'@example.test', 'phone' => $phone, 'updated_at' => '2026-01-01 00:00:00']);
        $ids = array_map($write, ['+970599123456', '569123456', '0599000009', '12345', null]);
        $before = DB::table('users')->orderBy('id')->get()->map(fn (object $user): array => [...(array) $user, 'phone' => null])->all();

        (require database_path('migrations/2026_12_26_140000_save_phone_numbers_in_one_format.php'))->up();

        $after = DB::table('users')->orderBy('id')->get()->map(fn (object $user): array => [...(array) $user, 'phone' => null])->all();
        $this->assertSame(['0599123456', '0569123456', '0599000009', '12345', null], DB::table('users')->whereIn('id', $ids)->orderBy('id')->pluck('phone')->all());
        $this->assertSame($rider->phone, $rider->fresh()->phone);
        $this->assertSame($before, $after);
    }
}
