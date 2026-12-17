<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaLibraryPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_picker_gets_newest_images_twenty_at_a_time(): void
    {
        $this->actingAs(User::create(['name' => 'A', 'email' => 'a'.uniqid().'@example.org', 'password' => 'long-test-password', 'role' => 'super_admin']), 'web');
        Media::query()->delete();
        $base = ['folder' => 'uploads', 'size' => 1];
        foreach (range(1, 25) as $i) {
            Media::create($base + ['path' => "uploads/i$i.jpg", 'url' => "/storage/uploads/i$i.jpg", 'original_name' => "i$i.jpg", 'mime_type' => 'image/jpeg']);
        }
        Media::create($base + ['path' => 'uploads/doc.pdf', 'url' => '/storage/uploads/doc.pdf', 'original_name' => 'doc.pdf', 'mime_type' => 'application/pdf']);

        $first = $this->getJson('/api/media?type=image&per_page=20&page=1')->assertOk();
        $first->assertJsonPath('total', 25)->assertJsonPath('lastPage', 2)->assertJsonCount(20, 'data');
        $this->assertSame('i25.jpg', $first->json('data.0.original_name'));

        $this->getJson('/api/media?type=image&per_page=20&page=2')->assertJsonCount(5, 'data');
        $this->assertCount(26, $this->getJson('/api/media')->json(), 'Full list still works for the media page');
    }
}
