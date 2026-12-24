{{-- Bandeau persistant : « X vous invite à rejoindre son live ». Alimenté par /live/invitations (interrogé toutes les 20 s). --}}
<div class="live-invites" x-data="liveInvites()" x-init="init()" x-show="items.length" x-cloak data-live-invites>
    <template x-for="i in items" :key="i.live_id">
        <div class="live-invite-card">
            <img :src="i.avatar" alt="">
            <div class="live-invite-txt"><b x-text="i.host"></b><span>{{ __('vous invite à rejoindre son live') }}<template x-if="i.title"><span x-text="' « ' + i.title + ' »'"></span></template></span></div>
            <button type="button" class="btn btn-primary btn-sm" @click="accept(i)" :disabled="busy" data-invite-accept>{{ __('Accepter') }}</button>
            <button type="button" class="btn btn-ghost btn-sm" @click="decline(i)" :disabled="busy" data-invite-decline>{{ __('Refuser') }}</button>
        </div>
    </template>
</div>
