<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Post;
use App\Models\SavedPost;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Garde-fous contre le retour des requêtes en boucle (N+1) sur les pages les plus visitées. */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['email_verified_at' => now()])->save();
        $u->assignRole('user');
        return $u;
    }

    /** Nombre de requêtes SQL d'une action, et la liste des requêtes. */
    private function requetes(callable $action): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();
        $log = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        return $log;
    }

    public function test_le_fil_ne_pose_pas_de_requete_par_publication(): void
    {
        $this->seed(RolesSeeder::class);
        $moi = $this->membre();
        $ami = $this->membre();
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $ami->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $posts = collect(range(1, 15))->map(fn ($i) => Post::factory()->create([
            'user_id' => $ami->id, 'postable_type' => User::class, 'postable_id' => $ami->id,
            'privacy' => 'friends', 'published_at' => now()->subMinutes($i),
        ]));
        SavedPost::create(['user_id' => $moi->id, 'post_id' => $posts[0]->id]);

        $log = $this->requetes(fn () => $this->actingAs($moi)->get(route('feed.index'))->assertOk()->assertSee($posts[0]->content));

        // Avant correction : une question de visibilité par bouton (commenter, réagir, partager) et par publication.
        $visibilite = collect($log)->filter(fn ($q) => str_contains($q, 'from "posts" where "posts"."id" ='))->count();
        $enregistres = collect($log)->filter(fn ($q) => str_contains($q, 'from "saved_posts" where'))->count();
        $this->assertLessThanOrEqual(2, $visibilite, "Visibilité interrogée {$visibilite} fois pour 15 publications");
        $this->assertLessThanOrEqual(1, $enregistres, 'État « enregistré » lu publication par publication');
        $this->assertLessThan(60, count($log), 'Le fil de 15 publications ne doit pas dépasser 60 requêtes ('.count($log).')');
    }

    public function test_la_publication_enregistree_est_reconnue_dans_le_fil(): void
    {
        $this->seed(RolesSeeder::class);
        $moi = $this->membre();
        $p = Post::factory()->create(['user_id' => $moi->id, 'postable_type' => User::class, 'postable_id' => $moi->id, 'privacy' => 'public', 'published_at' => now()]);
        SavedPost::create(['user_id' => $moi->id, 'post_id' => $p->id]);

        $this->actingAs($moi)->get(route('feed.index'))->assertOk()->assertSee('saved:true', false);
    }

    public function test_la_liste_des_conversations_compte_les_non_lus_en_une_requete(): void
    {
        $this->seed(RolesSeeder::class);
        $moi = $this->membre();
        $autres = collect(range(1, 8))->map(function () use ($moi) {
            $autre = $this->membre();
            $c = Conversation::create(['type' => 'private', 'created_by' => $moi->id]);
            $c->participants()->attach([$moi->id, $autre->id]);
            $c->messages()->create(['sender_id' => $autre->id, 'type' => 'text', 'content' => 'Coucou', 'sent_at' => now()]);
            $c->messages()->create(['sender_id' => $autre->id, 'type' => 'text', 'content' => 'Tu es là ?', 'sent_at' => now()]);
            return $c;
        });
        // Une conversation déjà lue : plus aucun non lu.
        $autres[0]->participants()->updateExistingPivot($moi->id, ['last_read_at' => now()->addMinute()]);

        $log = $this->requetes(fn () => $this->actingAs($moi)->get(route('messages.index'))->assertOk());
        // Les autres requêtes (réglages, rôles, annonces) ne dépendent pas du nombre de conversations.
        $touchantMessages = collect($log)->filter(fn ($q) => str_contains($q, 'from "messages"'))->count();
        $this->assertLessThanOrEqual(3, $touchantMessages, "Messages interrogés {$touchantMessages} fois pour 8 conversations");

        $data = $this->actingAs($moi)->get(route('messages.index'))->viewData('conversations');
        $byId = collect($data)->keyBy('id');
        $this->assertSame(0, $byId[$autres[0]->id]['unread_count']);
        $this->assertSame(2, $byId[$autres[1]->id]['unread_count']);
    }
}
