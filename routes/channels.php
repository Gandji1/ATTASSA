<?php
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('conversation.{conversationId}', function ($user, $conversationId) {
    return \App\Models\Conversation::find($conversationId)
        ?->participants()->where('user_id', $user->id)->exists();
});

Broadcast::channel('call.{callId}', function ($user, $callId) {
    $call = \App\Models\Call::find($callId);
    if (!$call) return false;
    return $call->initiator_id === $user->id
        || $call->participants()->where('user_id', $user->id)->exists()
        || ($call->conversation && $call->conversation->participants()->where('user_id', $user->id)->exists());
});

Broadcast::channel('live.{liveId}', function ($user, $liveId) {
    // Public — tous peuvent rejoindre
    return ['id' => $user->id, 'name' => $user->full_name, 'avatar' => $user->avatar_url];
});
