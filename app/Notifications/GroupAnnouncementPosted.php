<?php
namespace App\Notifications;
use App\Models\Group;
use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class GroupAnnouncementPosted extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Group $group, public Post $post) {}
    public function via($n): array { return ['database']; }
    public function toArray($n): array
    {
        return ['type' => 'group_announcement', 'message' => "Annonce dans « {$this->group->name} » : ".\Illuminate\Support\Str::limit((string) $this->post->content, 80),
            'group_id' => $this->group->id, 'url' => "/groups/{$this->group->slug}"];
    }
}
