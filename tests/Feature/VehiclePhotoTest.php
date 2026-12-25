<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VehiclePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CreatesTransitData;
use Tests\TestCase;

class VehiclePhotoTest extends TestCase
{
    use CreatesTransitData;
    use RefreshDatabase;

    private const string JPEG = '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5ID0gMzAK/9sAQwAbEhQXFBEbFxYXHhwbIChCKyglJShROj0wQmBVZWRfVV1baniZgWpxkHNbXYW1hpCeo6utq2eAvMm6pseZqKuk/9sAQwEcHh4oIyhOKytOpG5dbqSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSk/8AAEQgAAwAEAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8AgooorQ84/9k=';

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAQAAAADCAIAAAA7ljmRAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFElEQVQImWMU6WligAEmBiSAwgEAKhgBKFTKyu4AAAAASUVORK5CYII=';

    private const string WEBP = 'UklGRjAAAABXRUJQVlA4ICQAAABwAQCdASoEAAMABABoJaACdAFAAAD+338ZO/u/8W/aP72woAA=';

    /**
     * @return array<string, array{string, string}>
     */
    public static function acceptedPhotos(): array
    {
        return [
            'JPEG' => ['image/jpeg', self::JPEG],
            'PNG' => ['image/png', self::PNG],
            'WebP' => ['image/webp', self::WEBP],
        ];
    }

    #[DataProvider('acceptedPhotos')]
    public function test_real_photo_gets_an_address_of_its_own_that_shows_the_same_picture(string $type, string $picture): void
    {
        $driver = $this->createDriver();

        $this->saveVehicle($driver, ["data:{$type};base64,{$picture}"])->assertOk();

        $photos = $driver->vehicle->fresh()->photos;
        $this->assertSame(['/photos/'.hash('sha256', base64_decode($picture))], $photos);
        $response = $this->get($photos[0]);
        $response->assertOk()->assertHeader('Content-Type', $type);
        $this->assertSame(base64_decode($picture), $response->getContent());
    }

    #[TestWith(['/images/sample-car.svg'])]
    #[TestWith(['/images/sample-ajala.svg'])]
    public function test_picture_that_a_new_vehicle_starts_with_can_stay(string $sample): void
    {
        $driver = $this->createDriver();

        $this->saveVehicle($driver, [$sample])->assertOk();

        $this->assertSame([$sample], $driver->vehicle->fresh()->photos);
    }

    public function test_photo_is_kept_by_phones_for_good_and_opens_no_session(): void
    {
        $driver = $this->createDriver();
        $this->saveVehicle($driver, [self::jpeg()])->assertOk();

        $response = $this->get($driver->vehicle->fresh()->photos[0]);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('immutable', $cacheControl);
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=31536000', $cacheControl);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_photo_that_does_not_exist_returns_404(): void
    {
        $response = $this->get('/photos/'.str_repeat('a', 64));

        $response->assertNotFound();
    }

    public function test_saving_the_vehicle_again_keeps_its_photos_without_sending_them(): void
    {
        $driver = $this->createDriver();
        $this->saveVehicle($driver, [self::jpeg(), self::png()])->assertOk();
        $photos = $driver->vehicle->fresh()->photos;

        $this->saveVehicle($driver, array_reverse($photos))->assertOk();

        $this->assertSame(array_reverse($photos), $driver->vehicle->fresh()->photos);
        $this->get($photos[0])->assertOk();
        $this->get($photos[1])->assertOk();
    }

    public function test_form_that_arrives_twice_saves_each_photo_once(): void
    {
        $driver = $this->createDriver();

        $this->saveVehicle($driver, [self::jpeg(), self::jpeg()])->assertOk();
        $this->saveVehicle($driver, [self::jpeg(), self::jpeg()])->assertOk();

        $this->assertCount(2, $driver->vehicle->fresh()->photos);
        $this->assertSame(1, VehiclePhoto::count());
    }

    public function test_photo_that_the_driver_removes_is_deleted(): void
    {
        $driver = $this->createDriver();
        $this->saveVehicle($driver, [self::jpeg(), self::png()])->assertOk();
        [$removed, $kept] = $driver->vehicle->fresh()->photos;

        $this->saveVehicle($driver, [$kept])->assertOk();

        $this->get($removed)->assertNotFound();
        $this->get($kept)->assertOk();
    }

    public function test_removing_a_photo_does_not_touch_the_same_photo_of_another_driver(): void
    {
        $driver = $this->createDriver();
        $other = User::factory()->create(['role' => 'driver']);
        $this->saveVehicle($driver, [self::jpeg()])->assertOk();
        $this->saveVehicle($other, [self::jpeg()])->assertOk();

        $this->saveVehicle($driver, [])->assertOk();

        $this->get($other->vehicle->fresh()->photos[0])->assertOk();
    }

    public function test_photo_of_another_driver_can_not_be_taken_over(): void
    {
        $other = $this->createDriver();
        $this->saveVehicle($other, [self::jpeg()])->assertOk();
        $driver = User::factory()->create(['role' => 'driver']);

        $response = $this->saveVehicle($driver, $other->vehicle->fresh()->photos);

        $response->assertUnprocessable();
        $this->assertNull($driver->vehicle()->first());
    }

    public function test_photos_from_before_the_change_move_to_their_own_address_and_back(): void
    {
        $older = [self::jpeg(), '/images/sample-car.svg', self::png()];
        $driver = $this->createDriver(['photos' => $older]);
        $withoutPhotos = User::factory()->create(['role' => 'driver']);
        DB::table('vehicles')->insert(['driver_id' => $withoutPhotos->id, 'type' => 'car', 'seat_count' => 4, 'photos' => null]);
        $migration = require database_path('migrations/2026_12_25_170001_move_vehicle_photos_to_their_own_table.php');

        $migration->up();
        $migration->up();

        $photos = $driver->vehicle->fresh()->photos;
        $this->assertSame(['/photos/'.hash('sha256', base64_decode(self::JPEG)), '/images/sample-car.svg', '/photos/'.hash('sha256', base64_decode(self::PNG))], $photos);
        $this->get($photos[0])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertNull($withoutPhotos->vehicle->photos);
        $migration->down();
        $this->assertSame($older, $driver->vehicle->fresh()->photos);
    }

    public function test_older_photo_that_is_not_a_picture_never_gets_an_address(): void
    {
        $drawing = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $driver = $this->createDriver(['photos' => [$drawing, self::png()]]);

        (require database_path('migrations/2026_12_25_170001_move_vehicle_photos_to_their_own_table.php'))->up();

        $this->assertSame(['/photos/'.hash('sha256', base64_decode(self::PNG))], $driver->vehicle->fresh()->photos);
        $this->assertSame(1, VehiclePhoto::count());
    }

    public function test_photo_type_is_read_from_the_picture_and_not_from_its_label(): void
    {
        $driver = $this->createDriver();

        $this->saveVehicle($driver, ['data:image/jpeg;base64,'.self::PNG])->assertOk();

        $this->get($driver->vehicle->fresh()->photos[0])->assertHeader('Content-Type', 'image/png');
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refusedPhotos(): array
    {
        $hugePicture = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 30000, 30000)."\x08\x02\x00\x00\x00".pack('N', 0);

        return [
            'link to another website' => ['https://example.com/car.jpg'],
            'script link' => ['javascript:alert(1)'],
            'web page' => ['data:text/html;base64,'.base64_encode('<b>x</b>')],
            'SVG drawing' => ['data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>')],
            'program with a photo label' => ['data:image/jpeg;base64,'.base64_encode('<?php echo 1;')],
            'photo label with nothing after it' => ['data:image/jpeg;base64,'],
            'text that is not a photo' => ['data:image/jpeg;base64,"><b>x</b>'],
            'other file of the app' => ['/images/../../.env'],
            'GIF, which is a picture of another type' => ['data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'],
            'photo address that nobody has' => ['/photos/'.str_repeat('a', 64)],
            'photo over 1 MB' => ['data:image/jpeg;base64,'.base64_encode(base64_decode(self::JPEG).str_repeat('x', 1024 * 1024))],
            'small file that opens as a huge picture' => ['data:image/png;base64,'.base64_encode($hugePicture)],
            'list' => [['data:image/jpeg;base64,'.self::JPEG]],
        ];
    }

    #[DataProvider('refusedPhotos')]
    public function test_anything_else_is_refused_and_the_saved_photos_stay(mixed $photo): void
    {
        $driver = $this->createDriver(['seat_count' => 7]);
        $this->saveVehicle($driver, [self::jpeg()], seats: 7)->assertOk();
        $saved = $driver->vehicle->fresh()->photos;

        $this->saveVehicle($driver, [self::png(), $photo])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'الصورة رقم 2 غير مقبولة. احذفها واختر صورة JPEG أو PNG أو WebP لا تزيد عن 1 ميجابايت.');

        $this->assertSame($saved, $driver->vehicle->fresh()->photos);
        $this->get($saved[0])->assertOk();
        $this->assertSame(7, $driver->vehicle->fresh()->seat_count);
    }

    public function test_uploaded_file_is_never_written_to_the_server(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $driver = $this->createDriver();

        $this->actingAs($driver)->post('/api/driver/vehicle', [
            'type' => 'car',
            'seat_count' => 4,
            'photo_files' => [UploadedFile::fake()->create('photo.php', 10)],
        ])->assertOk();

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], $driver->vehicle->fresh()->photos);
    }

    /**
     * @param  list<mixed>  $photos
     */
    private function saveVehicle(User $driver, array $photos, int $seats = 4): TestResponse
    {
        return $this->actingAs($driver->fresh())->postJson('/api/driver/vehicle', ['type' => 'car', 'seat_count' => $seats, 'photos' => $photos]);
    }

    private static function jpeg(): string
    {
        return 'data:image/jpeg;base64,'.self::JPEG;
    }

    private static function png(): string
    {
        return 'data:image/png;base64,'.self::PNG;
    }
}
