<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\NotificationChannels;
use PHPUnit\Framework\TestCase;

/** Règles de choix des canaux (sans base de données). */
class NotificationChannelsTest extends TestCase
{
    private function user(?array $prefs): User
    {
        $u = new User();
        $u->notification_preferences = $prefs;
        return $u;
    }

    public function test_valeurs_par_defaut(): void
    {
        $u = $this->user(null);
        $this->assertFalse(NotificationChannels::wants($u, 'email', 'comments'));
        $this->assertTrue(NotificationChannels::wants($u, 'email', 'payments'));
        $this->assertTrue(NotificationChannels::wants($u, 'push', 'comments'));
        $this->assertFalse(NotificationChannels::wants($u, 'push', 'likes'));
    }

    public function test_choix_explicite_et_categorie_coupee(): void
    {
        $this->assertTrue(NotificationChannels::wants($this->user(['email_comments' => true]), 'email', 'comments'));
        $this->assertTrue(NotificationChannels::wants($this->user(['push_likes' => true]), 'push', 'likes'));
        $this->assertFalse(NotificationChannels::wants($this->user(['push_comments' => false]), 'push', 'comments'));
        $this->assertFalse(NotificationChannels::wants($this->user(['comments' => false, 'email_comments' => true, 'push_comments' => true]), 'email', 'comments'));
        $this->assertFalse(NotificationChannels::wants($this->user(['comments' => false, 'push_comments' => true]), 'push', 'comments'));
    }

    public function test_notifications_de_securite_sans_categorie(): void
    {
        $u = $this->user(['likes' => false]);
        $this->assertTrue(NotificationChannels::wants($u, 'push', null));
        $this->assertFalse(NotificationChannels::wants($u, 'email', null));
    }

    public function test_les_messages_ne_portent_que_le_push(): void
    {
        $this->assertTrue(NotificationChannels::messagePushWanted($this->user(null)));
        $this->assertFalse(NotificationChannels::messagePushWanted($this->user(['messages' => false])));
        $this->assertNotContains('messages', NotificationChannels::channelKeys());
    }
}
