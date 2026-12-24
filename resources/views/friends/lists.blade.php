@extends('layouts.app')
@section('title','Listes d\'amis')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6"
     x-data="friendLists(@js($lists->map(fn($l)=>['id'=>$l->id,'name'=>$l->name,'is_default'=>(bool)$l->is_default,'members'=>$l->friends->pluck('id')->values()])->values()), @js($friends->map(fn($f)=>['id'=>$f->id,'name'=>$f->full_name,'avatar'=>$f->avatar_url])->values()))">
    <div class="flex items-center justify-between mb-2">
        <h1 class="text-2xl font-bold">{{ __('Listes d\'amis') }}</h1>
        <a href="{{ route('friends.index') }}" class="btn-ghost text-sm">{{ __('← Amis') }}</a>
    </div>
    <p class="text-sm text-muted mb-6">{{ __('Les listes servent à choisir qui voit une publication : « Amis proches », « Amis sauf… », audience personnalisée.') }}</p>

    <form @submit.prevent="create()" class="card card-body flex gap-2 mb-6">
        <input x-model="newName" maxlength="60" placeholder="{{ __('Nom de la nouvelle liste') }}" class="input flex-1" required>
        <button class="btn-primary">{{ __('Créer') }}</button>
    </form>

    <div class="space-y-4">
        <template x-for="list in lists" :key="list.id">
            <div class="card card-body">
                <div class="flex items-center gap-2 mb-3">
                    <input x-model="list.name" @change="rename(list)" maxlength="60" class="input font-semibold flex-1">
                    <span class="text-xs text-muted" x-text="list.members.length + ' ami(s)'"></span>
                    <button @click="remove(list)" class="btn-ghost text-xs text-red-500">{{ __('Supprimer') }}</button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-1 max-h-64 overflow-y-auto">
                    <template x-for="f in friends" :key="f.id">
                        <label class="flex items-center gap-2 p-1.5 rounded hover:bg-gray-50 cursor-pointer">
                            <input type="checkbox" :checked="list.members.includes(f.id)" @change="toggle(list, f, $event.target.checked)">
                            <img :src="f.avatar" class="avatar avatar-xs">
                            <span class="text-sm truncate" x-text="f.name"></span>
                        </label>
                    </template>
                    <p x-show="!friends.length" class="text-sm text-muted col-span-2">{{ __('Ajoutez d\'abord des amis.') }}</p>
                </div>
            </div>
        </template>
    </div>
</div>
@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('friendLists', (lists, friends) => ({
        lists, friends, newName: '',
        async create() {
            const l = await act('/friends/lists', 'POST', {name: this.newName});
            this.lists.push({id: l.id, name: l.name, is_default: false, members: []});
            this.newName = '';
        },
        async rename(list) { await act('/friends/lists/' + list.id, 'PUT', {name: list.name}); toast('Liste renommée', 'success'); },
        async remove(list) {
            if (!confirm('Supprimer la liste « ' + list.name + ' » ? Les publications qui l\'utilisent comme audience seront aussi concernées.')) return;
            await act('/friends/lists/' + list.id, 'DELETE');
            this.lists = this.lists.filter(l => l.id !== list.id);
        },
        async toggle(list, f, on) {
            try {
                if (on) { await act('/friends/lists/' + list.id + '/members', 'POST', {user_id: f.id}); list.members.push(f.id); }
                else { await act('/friends/lists/' + list.id + '/members/' + f.id, 'DELETE'); list.members = list.members.filter(i => i !== f.id); }
            } catch (e) { /* toast déjà affiché */ }
        },
    }));
});
</script>
@endpush
@endsection
