<?php
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('conversation.{conversationId}', function ($user, $conversationId) {
    return \App\Models\Conversation::find($conversationId)?->hasActiveMember($user->id) ?? false;
});

Broadcast::channel('call.{callId}', function ($user, $callId) {
    $call = \App\Models\Call::find($callId);
    if (!$call) return false;
    return $call->initiator_id === $user->id
        || $call->participants()->where('user_id', $user->id)->exists()
        || ($call->conversation && $call->conversation->participants()->where('user_id', $user->id)->exists());
});

Broadcast::channel('live.{liveId}', function ($user, $liveId) {
    // Canal privé : mêmes règles que la page du live (confidentialité, amis, blocages, invités)
    $live = \App\Models\Live::find($liveId);
    return $live && $live->canBeWatchedBy($user);
});

// Fil d'actualité en direct : tout membre connecté et non banni peut écouter « il y a du nouveau » (aucun contenu n'y circule).
Broadcast::channel('feed', fn ($user) => (bool) $user->is_active);

// Salle de jeu à deux : seuls l'hôte et l'invité (course et football en temps réel)
Broadcast::channel('game.{roomId}', function ($user, $roomId) {
    $room = \App\Models\GameRoom::find($roomId);
    return $room && $room->hasPlayer($user->id) && in_array($room->status, ['waiting', 'playing'], true);
});
