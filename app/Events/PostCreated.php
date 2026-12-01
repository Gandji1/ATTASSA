<?php
namespace App\Events;
use App\Models\Post;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PostCreated implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Post $post) {}
    public function broadcastOn(): array { return [new PrivateChannel('user.'.$this->post->user_id)]; }
    public function broadcastWith(): array { return ['post_id' => $this->post->id]; }
}
