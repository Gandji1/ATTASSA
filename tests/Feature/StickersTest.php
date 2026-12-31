<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\Sticker;
use App\Models\StickerPack;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StickersTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_pack_payant_s_achete_une_fois_puis_se_reutilise(): void
    {
        $membre = User::factory()->create();
        $ami = User::factory()->create();
        $pack = StickerPack::where('price', '>', 0)->firstOrFail();
        $sticker = $pack->stickers()->firstOrFail();
        $conversation = Conversation::privateBetween($membre, $ami);
        $envoi = fn () => $this->actingAs($membre)->postJson("/messages", ['conversation_id' => $conversation->id, 'sticker_id' => $sticker->id]);

        $envoi()->assertForbidden();
        $this->actingAs($membre)->postJson("/stickers/packs/{$pack->id}/acheter")->assertStatus(400); // portefeuille vide

        Wallet::forUser($membre)->update(['balance' => $pack->price + 50]);
        $this->actingAs($membre)->postJson("/stickers/packs/{$pack->id}/acheter")->assertOk();
        $this->actingAs($membre)->postJson("/stickers/packs/{$pack->id}/acheter")->assertStatus(422); // jamais payé deux fois

        $this->assertEquals(50, (float) Wallet::forUser($membre)->balance);
        $this->assertDatabaseHas('platform_revenues', ['source' => 'autocollants', 'payer_id' => $membre->id]);
        $envoi()->assertCreated()->assertJsonFragment(['type' => 'sticker']);
    }

    public function test_commentaire_reponse_creation_personnelle_et_favori(): void
    {
        Storage::fake(config('filesystems.default'));
        Storage::fake(media_disk());
        $membre = User::factory()->create();
        $autre = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $autre->id, 'privacy' => 'public']);
        $offert = StickerPack::where('price', 0)->where('slug', '!=', 'gif')->firstOrFail()->stickers()->firstOrFail();

        $parent = $this->actingAs($membre)->postJson("/posts/{$post->id}/comments", ['sticker_id' => $offert->id])
            ->assertSuccessful()->json();
        $this->assertNotEmpty($parent['sticker_url']);
        $this->actingAs($autre)->postJson("/posts/{$post->id}/comments", ['sticker_id' => $offert->id, 'parent_id' => $parent['id']])->assertSuccessful();
        $this->assertSame(2, Comment::whereNotNull('sticker_url')->count());

        $this->actingAs($membre)->post('/stickers', ['file' => UploadedFile::fake()->image('moi.png', 600, 600)], ['Accept' => 'application/json'])->assertSuccessful();
        $mien = Sticker::where('owner_id', $membre->id)->firstOrFail();
        // La création d'un membre n'est pas à la disposition des autres tant qu'ils ne l'ont pas gardée
        $this->actingAs($autre)->postJson("/posts/{$post->id}/comments", ['sticker_id' => $mien->id])->assertForbidden();
        $this->actingAs($autre)->postJson('/stickers/garder', ['url' => $mien->url])->assertOk();
        $this->actingAs($autre)->postJson("/posts/{$post->id}/comments", ['sticker_id' => $mien->id])->assertSuccessful();
        $this->actingAs($autre)->deleteJson("/stickers/{$mien->id}")->assertForbidden();
    }
}
