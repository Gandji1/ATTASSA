<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Services\WordFilterService;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Filtre des mots interdits : masquage / refus / désactivation, mots entiers, et branchement sur les saisies des membres. */
class FiltreMotsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function regle(array $mots, string $mode = 'mask'): void
    {
        Setting::set('banned_words', $mots);
        Setting::set('word_filter_mode', $mode);
    }

    private function membre(): User
    {
        $u = User::factory()->create(); $u->assignRole('user');
        return $u;
    }

    public function test_masque_des_mots_entiers_sans_casse_et_sans_faux_positif(): void
    {
        $this->regle(['sot', 'espèce de brute']);
        $f = app(WordFilterService::class);
        $this->assertSame('Quel *** !', $f->apply('Quel SOT !'));
        $this->assertSame('Un *************** ici', $f->apply('Un espèce de brute ici'));
        $this->assertSame('Sotheby et assotie', $f->apply('Sotheby et assotie'), 'un mot contenu dans un autre n\'est pas touché');
        $this->assertSame('Il est ***, ***.', $f->apply('Il est sot, sot.'));
        $this->assertSame('', $f->apply(''));
        $this->assertNull($f->apply(null));
    }

    public function test_mots_accentues_et_caracteres_speciaux(): void
    {
        $this->regle(['crétin', 'c++']);
        $f = app(WordFilterService::class);
        $this->assertSame('un ****** fini', $f->apply('un CRÉTIN fini'));
        $this->assertSame('crétinerie', $f->apply('crétinerie'));
    }

    public function test_le_mode_refus_leve_une_erreur_de_validation(): void
    {
        $this->regle(['sot'], 'reject');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(WordFilterService::class)->apply('Quel sot', 'content');
    }

    public function test_le_mode_desactive_laisse_tout_passer(): void
    {
        $this->regle(['sot'], 'off');
        $this->assertSame('Quel sot', app(WordFilterService::class)->apply('Quel sot'));
    }

    public function test_publication_commentaire_et_modification_sont_filtres(): void
    {
        $this->regle(['sot']);
        $u = $this->membre();
        $id = $this->actingAs($u)->postJson('/posts', ['content' => 'Un sot passe', 'privacy' => 'public'])->assertCreated()->json('data.id') ?? Post::latest('id')->value('id');
        $post = Post::findOrFail($id);
        $this->assertSame('Un *** passe', $post->content);

        $this->actingAs($u)->postJson("/posts/{$post->id}/comments", ['content' => 'Quel sot'])->assertSuccessful();
        $this->assertSame('Quel ***', Comment::latest('id')->first()->content);

        $this->actingAs($u)->putJson("/posts/{$post->id}", ['content' => 'Encore un sot'])->assertSuccessful();
        $this->assertSame('Encore un ***', $post->fresh()->content);
    }

    public function test_en_mode_refus_rien_n_est_enregistre(): void
    {
        $this->regle(['sot'], 'reject');
        $u = $this->membre();
        $this->actingAs($u)->postJson('/posts', ['content' => 'Un sot passe', 'privacy' => 'public'])
            ->assertStatus(422)->assertJsonValidationErrors('content');
        $this->assertSame(0, Post::count());
    }

    public function test_message_et_biographie_sont_filtres(): void
    {
        $this->regle(['sot']);
        $a = $this->membre(); $b = $this->membre();
        $conv = Conversation::privateBetween($a, $b);
        $this->actingAs($a)->postJson("/messages", ["conversation_id" => $conv->id, "content" => "tu es sot"])->assertSuccessful();
        $this->assertSame('tu es ***', $conv->messages()->latest('id')->first()->content);

        $this->actingAs($a)->putJson('/profile', ['first_name' => $a->first_name, 'last_name' => $a->last_name, 'bio' => 'Je suis sot'])->assertSuccessful();
        $this->assertSame('Je suis ***', $a->fresh()->bio);
    }

    public function test_l_administrateur_saisit_la_liste_un_mot_par_ligne(): void
    {
        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('word_filter_mode')->assertSee('Un mot ou une expression par ligne');
        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => [
            'banned_words' => "  Idiot \nSOT\n\nidiot\n",
            'word_filter_mode' => 'reject',
        ]])->assertOk();
        $this->assertSame(['idiot', 'sot'], Setting::get('banned_words'));
        $this->assertSame('reject', Setting::get('word_filter_mode'));

        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => ['word_filter_mode' => 'n-importe-quoi']])->assertOk();
        $this->assertSame('reject', Setting::get('word_filter_mode'), 'un mode inconnu est ignoré');
        $this->actingAs($admin)->get('/admin/settings')->assertSee("idiot\nsot", false);
    }

    public function test_un_membre_ne_peut_pas_modifier_la_liste(): void
    {
        $this->actingAs($this->membre())->putJson('/admin/settings', ['settings' => ['banned_words' => 'x']])->assertForbidden();
    }
}
