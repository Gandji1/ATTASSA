<?php
namespace App\Notifications;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PagePostPublished extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Page $page, public Post $post) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'page_post','message'=>"{$this->page->name} a publié une nouvelle publication",'post_id'=>$this->post->id,'page_id'=>$this->page->id,'sender_name'=>$this->page->name,'sender_avatar'=>$this->page->avatar_url,'url'=>"/posts/{$this->post->id}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
