<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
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
     * @return array<string, array{string}>
     */
    public static function acceptedPhotos(): array
    {
        return [
            'JPEG' => ['data:image/jpeg;base64,'.self::JPEG],
            'PNG' => ['data:image/png;base64,'.self::PNG],
            'WebP' => ['data:image/webp;base64,'.self::WEBP],
            'the picture a new car starts with' => ['/images/sample-car.svg'],
            'the picture a new ajala starts with' => ['/images/sample-ajala.svg'],
        ];
    }

    #[DataProvider('acceptedPhotos')]
    public function test_real_photo_is_saved(string $photo): void
    {
        $driver = $this->createDriver();

        $this->saveVehicle($driver, [$photo])->assertOk();

        $this->assertSame([$photo], $driver->vehicle->fresh()->photos);
    }

    public function test_photo_type_is_read_from_the_picture_and_not_from_its_label(): void
    {
        $driver = $this->createDriver();

        $this->saveVehicle($driver, ['data:image/jpeg;base64,'.self::PNG])->assertOk();

        $this->assertSame(['data:image/png;base64,'.self::PNG], $driver->vehicle->fresh()->photos);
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
            'photo over 1 MB' => ['data:image/jpeg;base64,'.base64_encode(base64_decode(self::JPEG).str_repeat('x', 1024 * 1024))],
            'small file that opens as a huge picture' => ['data:image/png;base64,'.base64_encode($hugePicture)],
            'list' => [['data:image/jpeg;base64,'.self::JPEG]],
        ];
    }

    #[DataProvider('refusedPhotos')]
    public function test_anything_else_is_refused_and_the_saved_photos_stay(mixed $photo): void
    {
        $saved = 'data:image/jpeg;base64,'.self::JPEG;
        $driver = $this->createDriver(['photos' => [$saved], 'seat_count' => 7]);

        $this->saveVehicle($driver, [$saved, $photo])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'الصورة رقم 2 غير مقبولة. احذفها واختر صورة JPEG أو PNG أو WebP لا تزيد عن 1 ميجابايت.');

        $this->assertSame([$saved], $driver->vehicle->fresh()->photos);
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
    private function saveVehicle(User $driver, array $photos): TestResponse
    {
        return $this->actingAs($driver)->postJson('/api/driver/vehicle', ['type' => 'car', 'seat_count' => 4, 'photos' => $photos]);
    }
}
