/**
 * ATTASA BOOK — app.js v3.0
 * Alpine.js stores + composants + Echo WebSocket + PWA
 */

import './bootstrap.js';
import Alpine from 'alpinejs';
import persist  from '@alpinejs/persist';
import collapse from '@alpinejs/collapse';
import focus    from '@alpinejs/focus';
import intersect from '@alpinejs/intersect';
import morph    from '@alpinejs/morph';

Alpine.plugin(persist);
Alpine.plugin(collapse);
Alpine.plugin(focus);
Alpine.plugin(intersect);
Alpine.plugin(morph);

/* ─────────────────────────────────────────────────────────────
   STORE : THÈME DUAL
───────────────────────────────────────────────────────────── */
Alpine.store('theme', {
    current: Alpine.$persist('orange').as('attasa_theme'),

    init() {
        this.apply(this.current);
        // Sync depuis la BDD si connecté
        const metaUserId = document.querySelector('meta[name="auth-user-id"]');
        if (metaUserId) {
            fetch('/settings/theme-get').then(r => r.json()).then(d => {
                if (d.theme && d.theme !== this.current) {
                    this.apply(d.theme);
                }
            }).catch(() => {});
        }
    },

    apply(theme) {
        this.current = theme;
        document.documentElement.setAttribute('data-theme', theme);
        // Couleur de la navbar mobile (meta theme-color)
        const colors = { orange:'#F97316', blue:'#1877F2', dark:'#242526', 'dark-blue':'#242526' };
        let meta = document.querySelector('meta[name="theme-color"]');
        if (!meta) { meta = document.createElement('meta'); meta.name='theme-color'; document.head.appendChild(meta); }
        meta.content = colors[theme] || colors.orange;
    },

    toggle(t) {
        this.apply(t);
        fetch('/settings/theme', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
            body: JSON.stringify({ theme: t }),
        }).catch(() => {});
    },

    toggleDark() {
        const t = this.current === 'dark' ? 'orange'
                : this.current === 'dark-blue' ? 'blue'
                : this.current === 'blue' ? 'dark-blue'
                : 'dark';
        this.toggle(t);
    },
});

/* ─────────────────────────────────────────────────────────────
   STORE : NOTIFICATIONS
───────────────────────────────────────────────────────────── */
Alpine.store('notifications', {
    items: [],
    count: 0,
    loaded: false,

    async init() {
        await this.fetchCount();
        // Écouter les nouvelles notifs en temps réel
        if (window.Echo && window.authUserId) {
            window.Echo.private(`App.Models.User.${window.authUserId}`)
                .notification((notif) => {
                    this.count++;
                    this.items.unshift({
                        id:            notif.id || Date.now(),
                        message:       notif.message || notif.title || 'Nouvelle notification',
                        url:           notif.url || '#',
                        sender_avatar: notif.sender_avatar || '/images/default-avatar.svg',
                        created_at:    'À l\'instant',
                        read_at:       null,
                    });
                    if (this.items.length > 20) this.items.pop();
                    // Toast
                    window.toast(notif.message || 'Nouvelle notification', 'info', notif.url);
                });
        }
    },

    async fetchCount() {
        try {
            const r = await fetch('/notifications/count');
            const d = await r.json();
            this.count = d.count || 0;
        } catch {}
    },

    async loadItems() {
        if (this.loaded) return;
        try {
            const r = await fetch('/notifications?format=json&per_page=20');
            const d = await r.json();
            this.items = (d.data || []).map(n => ({
                id:            n.id,
                message:       n.data?.message || n.data?.title || 'Notification',
                url:           n.data?.url || '#',
                sender_avatar: n.data?.sender_avatar || '/images/default-avatar.svg',
                created_at:    n.human_time || n.created_at || '',
                read_at:       n.read_at,
            }));
            this.count = d.unread_count || 0;
            this.loaded = true;
        } catch {}
    },

    async markAllRead() {
        try {
            await fetch('/notifications/mark-all-read', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': window.csrfToken },
            });
            this.items.forEach(n => n.read_at = new Date().toISOString());
            this.count = 0;
        } catch {}
    },
});

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : CREATE POST MODAL
───────────────────────────────────────────────────────────── */
Alpine.data('createPost', () => ({
    open:         false,
    content:      '',
    type:         'text',
    privacy:      'friends',
    feeling:      '',
    feelingEmoji: '',
    bgColor:      '',
    location:     '',
    files:        [],
    previews:     [],
    pollOptions:  ['', ''],
    pollEndsAt:   '',
    pollMultiple: false,
    loading:      false,
    charLimit:    63206,
    tab:          'text', // text|photo|video|feeling|checkin|poll

    get charCount() { return this.content.length; },
    get charPct()   { return Math.min(100, (this.charCount / 280) * 100); },
    get canSubmit() { return (this.content.trim() || this.files.length || this.tab==='poll') && !this.loading; },

    open_modal() { this.open = true; this.$nextTick(() => this.$refs.textarea?.focus()); },
    close()      { this.open = false; this.reset(); },

    reset() {
        this.content=''; this.type='text'; this.privacy='friends';
        this.feeling=''; this.feelingEmoji=''; this.bgColor='';
        this.files=[]; this.previews=[]; this.location='';
        this.pollOptions=['','']; this.pollEndsAt=''; this.pollMultiple=false; this.tab='text'; this.loading=false;
    },

    onFileChange(e) {
        const newFiles = Array.from(e.target.files);
        this.files = [...this.files, ...newFiles].slice(0, 10);
        this.previews = [];
        this.files.forEach(f => {
            const reader = new FileReader();
            reader.onload = ev => this.previews.push({ url: ev.target.result, type: f.type });
            reader.readAsDataURL(f);
        });
        this.type = newFiles[0]?.type?.startsWith('video') ? 'video' : 'photo';
    },

    removeFile(i) {
        this.files.splice(i, 1);
        this.previews.splice(i, 1);
        if (!this.files.length) this.type = 'text';
    },

    addPollOption() { if (this.pollOptions.length < 6) this.pollOptions.push(''); },
    removePollOption(i) { if (this.pollOptions.length > 2) this.pollOptions.splice(i, 1); },

    async submit() {
        if (!this.canSubmit) return;
        this.loading = true;
        try {
            const fd = new FormData();
            fd.append('content', this.content);
            fd.append('type', this.tab === 'poll' ? 'poll' : this.type);
            fd.append('privacy', this.privacy);
            if (this.feeling)    { fd.append('feeling', this.feeling); fd.append('feeling_emoji', this.feelingEmoji); }
            if (this.bgColor)      fd.append('background_color', this.bgColor);
            if (this.location)     fd.append('location_name', this.location);
            this.files.forEach((f, i) => fd.append(`attachments[${i}]`, f));
            if (this.tab === 'poll') {
                this.pollOptions.filter(o => o.trim()).forEach((o,i) => fd.append(`poll_options[${i}]`, o));
                if (this.pollEndsAt) fd.append('poll_ends_at', this.pollEndsAt);
                if (this.pollMultiple) fd.append('poll_multiple', '1');
            }
            const r = await fetch('/posts', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' },
                body: fd,
            });
            if (!r.ok) {
                // Accept: application/json ci-dessus => Laravel renvoie 422 + JSON
                // au lieu d'une redirection 302 muette.
                const err = await r.json().catch(() => ({}));
                throw new Error(err.message || 'Erreur serveur');
            }
            window.toast(window.t('post_published') || 'Publication publiée !', 'success');
            this.close();
            // Injecter en haut du feed si présent
            const feed = document.getElementById('feed-list');
            if (feed) {
                const post = await r.json();
                const el = document.createElement('div');
                el.innerHTML = `<div class="animate-slide-down" id="post-${post.id}"></div>`;
                feed.prepend(el.firstElementChild);
            } else {
                setTimeout(() => location.reload(), 500);
            }
        } catch (err) {
            window.toast(err.message || 'Erreur lors de la publication', 'error');
        } finally {
            this.loading = false;
        }
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : RÉACTIONS
───────────────────────────────────────────────────────────── */
Alpine.data('reactions', (postId, initialType, initialCount) => ({
    postId,
    myReaction:    initialType,
    counts:        { total: initialCount },
    showBar:       false,
    pressTimer:    null,
    emojis: [
        { type:'like',  emoji:'👍', label:'J\'aime'   },
        { type:'love',  emoji:'❤️', label:'J\'adore'  },
        { type:'haha',  emoji:'😂', label:'Haha'      },
        { type:'wow',   emoji:'😮', label:'Wouah'     },
        { type:'sad',   emoji:'😢', label:'Triste'    },
        { type:'angry', emoji:'😡', label:'Grrr'      },
        { type:'pray',  emoji:'🙏', label:'Soutien'   },
    ],

    get activeEmoji() {
        const e = this.emojis.find(e => e.type === this.myReaction);
        return e ? e.emoji : '👍';
    },
    get activeLabel() {
        const e = this.emojis.find(e => e.type === this.myReaction);
        return e ? e.label : 'J\'aime';
    },

    startPress() {
        this.longPressed = false;
        this.pressTimer = setTimeout(() => { this.showBar = true; this.longPressed = true; }, 450);
    },
    endPress() { clearTimeout(this.pressTimer); },

    longPressed: false,
    quickReact() {
        clearTimeout(this.pressTimer);
        // Appui long (tactile) : la barre s'est ouverte, ce « clic » de relâchement ne doit pas réagir
        if (this.longPressed) { this.longPressed = false; return; }
        this.react(this.myReaction || 'like');
    },

    async react(type) {
        this.showBar = false;
        const prev = this.myReaction;
        this.myReaction = prev === type ? null : type;
        try {
            const r = await fetch(`/posts/${this.postId}/react`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                body: JSON.stringify({ type }),
            });
            if (!r.ok) throw new Error('react');
            const d = await r.json();
            this.counts = { total: d.total ?? 0, ...(d.counts || {}) };
            this.$dispatch('reactions-changed', { postId: this.postId, total: d.total ?? 0 });
        } catch { this.myReaction = prev; window.toast?.('Réaction impossible', 'error'); }
    },
}));

/* Texte → HTML sûr (échappé, puis #hashtags, @mentions et liens) — miroir de App\Support\RichText */
window.richText = function(text) {
    const esc = (t) => String(t ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    let html = esc(text);
    html = html.replace(/(^|[^\w"=/])(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/giu, (m, pre, url) => `${pre}<a href="${url}" target="_blank" rel="nofollow noopener noreferrer ugc" class="text-primary hover:underline break-all">${url}</a>`);
    return html.split(/(<a\b.*?<\/a>)/gis).map((part, i) => i % 2 ? part : part
        .replace(/(^|[^\w&])#([\p{L}\p{N}_]{1,60})/gu, (m, pre, t) => `${pre}<a href="/hashtag/${t.toLowerCase()}" class="text-primary hover:underline">#${t}</a>`)
        .replace(/(^|[^\w@])@([A-Za-z0-9._]{3,50})/g, (m, pre, n) => `${pre}<a href="/${n.replace(/\.+$/, '')}" class="text-primary font-medium hover:underline">@${n}</a>`)
    ).join('').replace(/\n/g, '<br>');
};

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : FIL DE COMMENTAIRES (2 niveaux, réactions, édition, épinglage)
───────────────────────────────────────────────────────────── */
Alpine.data('commentThread', (postId, meId, total, canComment) => ({
    postId, meId, total, canComment,
    items: [], loaded: false, loading: false, page: 1, last: 1,
    text: '', sending: false,
    replyTo: null, replyText: '',
    editing: null, editText: '',
    reactionTypes: [['like','👍'],['love','❤️'],['haha','😂'],['wow','😮'],['sad','😢'],['angry','😡']],
    pickerFor: null,

    rich(t) { return window.richText(t); },

    async open() { if (!this.loaded) await this.load(); },

    async load(more = false) {
        if (this.loading) return;
        this.loading = true;
        try {
            const page = more ? this.page + 1 : 1;
            const d = await window.act(`/posts/${this.postId}/comments?page=${page}`, 'GET');
            const rows = d.data.map(c => ({ ...c, replies: [], showReplies: false, repliesLoaded: false }));
            this.items = more ? this.items.concat(rows) : rows;
            this.page = d.current_page; this.last = d.last_page; this.total = d.total ?? this.total;
            this.canComment = d.can_comment;
            this.loaded = true;
            if (!more) this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
        } finally { this.loading = false; }
    },

    find(id) {
        for (const c of this.items) {
            if (c.id === id) return { c, list: this.items, parent: null };
            const r = c.replies.find(x => x.id === id);
            if (r) return { c: r, list: c.replies, parent: c };
        }
        return null;
    },

    async submit() {
        const content = this.text.trim();
        if (!content || this.sending) return;
        this.sending = true;
        try {
            const c = await window.act(`/posts/${this.postId}/comments`, 'POST', { content });
            this.items.unshift({ ...c, replies: [], showReplies: false, repliesLoaded: true });
            this.text = ''; this.total++;
            this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
        } finally { this.sending = false; }
    },

    startReply(c, mention = null) {
        this.replyTo = c.parent_id || c.id;
        this.replyText = mention ? `@${mention} ` : '';
        this.$nextTick(() => document.getElementById(`reply-input-${this.postId}`)?.focus());
    },

    async submitReply() {
        const content = this.replyText.trim();
        if (!content || this.sending) return;
        this.sending = true;
        try {
            const parent = this.items.find(c => c.id === this.replyTo);
            const r = await window.act(`/posts/${this.postId}/comments`, 'POST', { content, parent_id: this.replyTo });
            if (parent) {
                if (!parent.repliesLoaded) await this.toggleReplies(parent, true);
                if (!parent.replies.find(x => x.id === r.id)) parent.replies.push(r);
                parent.replies_count = parent.replies.length; parent.showReplies = true;
            }
            this.replyTo = null; this.replyText = ''; this.total++;
            this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
        } finally { this.sending = false; }
    },

    async toggleReplies(c, force = false) {
        if (!force && c.showReplies) { c.showReplies = false; return; }
        if (!c.repliesLoaded) {
            c.replies = await window.act(`/comments/${c.id}/replies`, 'GET');
            c.repliesLoaded = true;
        }
        c.showReplies = true;
    },

    async react(c, type) {
        this.pickerFor = null;
        const d = await window.act(`/comments/${c.id}/react`, 'POST', { type });
        c.my_reaction = d.my_reaction; c.reactions_total = d.total; c.reactions = d.counts;
    },

    startEdit(c) { this.editing = c.id; this.editText = c.content || ''; },

    async saveEdit(c) {
        const content = this.editText.trim();
        if (!content) return;
        const d = await window.act(`/comments/${c.id}`, 'PUT', { content });
        c.content = d.content; c.edited = true; this.editing = null;
    },

    async remove(c) {
        if (!confirm('Supprimer ce commentaire ?')) return;
        await window.act(`/comments/${c.id}`, 'DELETE');
        const f = this.find(c.id);
        if (!f) return;
        const removed = 1 + (f.parent ? 0 : (c.replies_count || 0));
        f.list.splice(f.list.indexOf(f.c), 1);
        if (f.parent) f.parent.replies_count = Math.max(0, (f.parent.replies_count || 1) - 1);
        this.total = Math.max(0, this.total - removed);
        this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
    },

    async togglePin(c) {
        await window.act(`/comments/${c.id}/${c.is_pinned ? 'unpin' : 'pin'}`, 'POST');
        await this.load();
    },

    report(c) { window.reportContent('App\\Models\\Comment', c.id); },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : ÉDITION / PARTAGE D'UNE PUBLICATION
───────────────────────────────────────────────────────────── */
Alpine.data('postManager', (init) => ({
    postId: init.id,
    content: init.content || '',
    editedAt: init.editedAt || null,
    privacy: init.privacy || 'friends',
    commentsDisabled: !!init.commentsDisabled,
    reactionsDisabled: !!init.reactionsDisabled,
    canChangePrivacy: !!init.canChangePrivacy,
    selLists: init.lists || [],
    selExcept: init.except || [],
    myLists: null,
    editOpen: false, shareOpen: false, saving: false,
    shareText: '', sharePrivacy: init.defaultPrivacy || 'friends',
    saved: !!init.saved,

    async openEdit() {
        this.editOpen = true;
        if (this.canChangePrivacy && this.myLists === null) {
            try { this.myLists = await window.act('/friends/lists/mine', 'GET', null, { silent: true }); } catch { this.myLists = []; }
        }
    },

    toggleIn(arr, id) { const i = arr.indexOf(id); i === -1 ? arr.push(id) : arr.splice(i, 1); },

    async saveEdit() {
        if (this.saving) return;
        if (this.privacy === 'custom' && !this.selLists.length && !this.selExcept.length) {
            return window.toast('Choisissez au moins une liste pour une audience personnalisée', 'warning');
        }
        this.saving = true;
        try {
            const body = { content: this.content, comments_disabled: this.commentsDisabled, reactions_disabled: this.reactionsDisabled };
            if (this.canChangePrivacy) {
                body.privacy = this.privacy;
                if (this.privacy === 'custom') body.privacy_custom = { lists: this.selLists, except: this.selExcept };
            }
            await window.act(`/posts/${this.postId}`, 'PUT', body);
            this.editedAt = new Date().toISOString();
            this.editOpen = false;
            this.$dispatch('post-updated', { content: this.content, privacy: this.privacy, commentsDisabled: this.commentsDisabled, reactionsDisabled: this.reactionsDisabled });
            window.toast('Publication modifiée', 'success');
        } finally { this.saving = false; }
    },

    async share() {
        if (this.saving) return;
        this.saving = true;
        try {
            await window.act(`/posts/${this.postId}/share`, 'POST', { message: this.shareText || null, privacy: this.sharePrivacy });
            this.shareOpen = false; this.shareText = '';
            window.toast('Publication partagée sur votre profil', 'success');
        } finally { this.saving = false; }
    },

    async remove() {
        if (!confirm('Supprimer définitivement cette publication ?')) return;
        await window.act(`/posts/${this.postId}`, 'DELETE');
        document.getElementById(`post-${this.postId}`)?.remove();
        window.toast('Publication supprimée', 'success');
    },

    async toggleSave() {
        const d = await window.act(`/posts/${this.postId}/save`, this.saved ? 'DELETE' : 'POST');
        this.saved = !!d.saved;
        window.toast(this.saved ? 'Publication enregistrée' : 'Retirée de vos enregistrements', 'success');
    },

    async hide() {
        await window.act(`/posts/${this.postId}/hide`, 'POST');
        document.getElementById(`post-${this.postId}`)?.remove();
        window.toast('Publication masquée', 'success');
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : MESSENGER
───────────────────────────────────────────────────────────── */
Alpine.data('messenger', (convId, meId, isGroup = false) => ({
    messages:      [],
    newMessage:    '',
    attachments:   [],
    sending:       false,
    replyTo:       null,
    partnerTyping: false,
    page:          1,
    hasMore:       false,
    loading:       true,
    pickerFor:     null,
    emojis:        ['👍', '❤️', '😂', '😮', '😢', '🙏'],
    recording:     false,
    mediaRec:      null,
    audioChunks:   [],
    _typeTimer:    null,
    _typingHide:   null,

    async init() {
        await this.loadMessages();
        this.$nextTick(() => this.scrollBottom());
        this.listenEcho();
        this.markRead();
        document.addEventListener('visibilitychange', () => { if (!document.hidden) this.markRead(); });
        window.addEventListener('focus', () => this.markRead());
    },

    headers(json = true) {
        const h = { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' };
        if (json) h['Content-Type'] = 'application/json';
        return h;
    },

    async loadMessages(prepend = false) {
        this.loading = true;
        try {
            const r = await fetch(`/messages/${convId}/messages?page=${this.page}`, { headers: { 'Accept': 'application/json' } });
            const d = await r.json();
            const msgs = (d.data || []).reverse();
            this.messages = prepend ? [...msgs, ...this.messages] : msgs;
            this.hasMore = d.current_page < d.last_page;
        } finally { this.loading = false; }
    },

    async loadMore() {
        if (!this.hasMore || this.loading) return;
        const el = this.$refs.chatBody, prev = el.scrollHeight;
        this.page++;
        await this.loadMessages(true);
        this.$nextTick(() => { el.scrollTop = el.scrollHeight - prev; });
    },

    onScroll(e) { if (e.target.scrollTop === 0) this.loadMore(); },

    addFiles(e) { this.attachments = [...this.attachments, ...Array.from(e.target.files)].slice(0, 10); e.target.value = ''; },
    removeFile(i) { this.attachments.splice(i, 1); },

    onKeydown(e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.send(); }
        else this.onType();
    },

    async send() {
        const text = this.newMessage.trim();
        if ((!text && !this.attachments.length) || this.sending) return;
        this.sending = true;
        try {
            // Un message par pièce jointe ; le texte accompagne la première.
            const files = this.attachments.length ? this.attachments : [null];
            for (let i = 0; i < files.length; i++) {
                const fd = new FormData();
                fd.append('conversation_id', convId);
                if (i === 0 && text) fd.append('content', text);
                if (i === 0 && this.replyTo) fd.append('reply_to_id', this.replyTo.id);
                if (files[i]) fd.append('attachments[]', files[i]);
                const r = await fetch('/messages', { method: 'POST', headers: this.headers(false), body: fd });
                if (!r.ok) { window.toast?.('Message non envoyé', 'error'); break; }
                this.push(await r.json());
            }
            this.newMessage = ''; this.attachments = []; this.replyTo = null;
            this.$nextTick(() => this.scrollBottom());
        } finally { this.sending = false; }
    },

    push(msg) {
        if (!this.messages.find(m => m.id === msg.id)) this.messages.push(msg);
    },

    setReply(msg) { this.replyTo = msg; this.$refs.input?.focus(); },

    /* ── Accusés de lecture ── */
    markRead() {
        if (document.hidden) return;
        fetch(`/messages/${convId}/read`, { method: 'POST', headers: this.headers() }).catch(() => {});
    },

    readers(msg) { return (msg.reads || []).filter(r => r.user_id !== meId); },
    isRead(msg)  { return this.readers(msg).length > 0; },
    readLabel(msg) {
        const n = this.readers(msg).length;
        if (!n) return '';
        return isGroup ? `Vu par ${n}` : 'Vu';
    },

    /* ── Réactions ── */
    groupedReactions(msg) {
        const g = {};
        (msg.reactions || []).forEach(r => { (g[r.emoji] ||= { emoji: r.emoji, count: 0, mine: false }); g[r.emoji].count++; if (r.user_id === meId) g[r.emoji].mine = true; });
        return Object.values(g);
    },

    async react(msg, emoji) {
        this.pickerFor = null;
        const r = await fetch(`/message/${msg.id}/react`, { method: 'POST', headers: this.headers(), body: JSON.stringify({ emoji }) });
        if (r.ok) msg.reactions = (await r.json()).reactions;
    },

    async remove(msg, forAll) {
        const r = await fetch(`/message/${msg.id}?for_all=${forAll ? 1 : 0}`, { method: 'DELETE', headers: this.headers() });
        if (r.ok) this.messages = this.messages.filter(m => m.id !== msg.id);
    },

    listenEcho() {
        if (!window.Echo) return;
        window.Echo.private(`conversation.${convId}`)
            .listen('.MessageSent', (e) => {
                if (!e.message) return;
                this.push(e.message);
                this.$nextTick(() => this.scrollBottom());
                this.markRead();
            })
            .listen('.MessagesRead', (e) => {
                this.messages.forEach(m => {
                    if (e.message_ids.includes(m.id) && !(m.reads || []).some(r => r.user_id === e.user_id)) {
                        (m.reads ||= []).push({ user_id: e.user_id, read_at: e.read_at });
                    }
                });
            })
            .listen('.MessageReactionChanged', (e) => {
                const m = this.messages.find(x => x.id === e.message_id);
                if (m) m.reactions = e.reactions;
            })
            .listen('.MessageDeleted', (e) => {
                this.messages = this.messages.filter(x => x.id !== e.message_id);
            })
            .listenForWhisper('typing', () => {
                this.partnerTyping = true;
                clearTimeout(this._typingHide);
                this._typingHide = setTimeout(() => this.partnerTyping = false, 2500);
            });
    },

    onType() {
        if (!window.Echo) return;
        clearTimeout(this._typeTimer);
        this._typeTimer = setTimeout(() => {
            window.Echo.private(`conversation.${convId}`).whisper('typing', { name: window.authUserName || '' });
        }, 300);
    },

    scrollBottom() {
        const el = this.$refs.chatBody;
        if (el) el.scrollTop = el.scrollHeight;
    },

    async startRecording() {
        if (!navigator.mediaDevices) return;
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        this.mediaRec    = new MediaRecorder(stream);
        this.audioChunks = [];
        this.mediaRec.ondataavailable = e => this.audioChunks.push(e.data);
        this.mediaRec.start();
        this.recording = true;
    },

    async stopRecording() {
        if (!this.mediaRec) return;
        this.mediaRec.onstop = async () => {
            this.mediaRec.stream.getTracks().forEach(t => t.stop());
            const blob = new Blob(this.audioChunks, { type: 'audio/webm' });
            const fd = new FormData();
            fd.append('conversation_id', convId);
            fd.append('attachments[]', blob, 'voice.webm');
            const r = await fetch('/messages', { method: 'POST', headers: this.headers(false), body: fd });
            if (r.ok) { this.push(await r.json()); this.$nextTick(() => this.scrollBottom()); }
        };
        this.mediaRec.stop();
        this.recording = false;
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : RECHERCHE GLOBALE
───────────────────────────────────────────────────────────── */
Alpine.data('globalSearch', () => ({
    query:           '',
    suggestions:     { users: [], pages: [], groups: [], hashtags: [] },
    showSuggestions: false,
    loading:         false,
    _timer:          null,

    async fetchSuggestions() {
        if (this.query.length < 2) { this.showSuggestions = false; return; }
        clearTimeout(this._timer);
        this._timer = setTimeout(async () => {
            this.loading = true;
            this.showSuggestions = true;
            try {
                const r = await fetch(`/search/suggest?q=${encodeURIComponent(this.query)}`);
                this.suggestions = await r.json();
            } catch {}
            this.loading = false;
        }, 200);
    },

    goSearch() {
        if (this.query.trim()) window.location = `/search?q=${encodeURIComponent(this.query)}`;
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : STORY VIEWER
───────────────────────────────────────────────────────────── */
Alpine.data('storyViewer', (stories) => ({
    stories:   stories || [],
    // Drapeau explicite : sans lui, « group » était vrai dès qu'une story
    // existait, donc le lecteur s'ouvrait seul au chargement du fil et le
    // bouton fermer ne le refermait pas.
    isOpen:    false,
    groupIdx:  0,
    storyIdx:  0,
    progress:  0,
    playing:   true,
    duration:  5000,
    _timer:    null,

    replyText: '',
    replySent: false,

    async sendReply(emoji = null) {
        const content = this.replyText.trim();
        if (!emoji && !content) return;
        const r = await fetch(`/stories/${this.story.id}/reply`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
            body: JSON.stringify(emoji ? { emoji } : { content }),
        });
        if (r.ok) { this.replyText = ''; this.replySent = true; setTimeout(() => this.replySent = false, 1500); }
        else window.toast?.('Réponse non envoyée', 'error');
    },

    /** Ouvre une mise à la une (à la une du profil) dans le même lecteur. */
    async openHighlight(id) {
        const r = await fetch(`/highlights/${id}`, { headers: { 'Accept': 'application/json' } });
        if (!r.ok) return window.toast?.('Contenu indisponible', 'error');
        const d = await r.json();
        this.stories = [{ user: d.user, stories: d.stories, is_highlight: true }];
        this.open(0, 0);
    },

    get group()   { return this.stories[this.groupIdx] || null; },
    get story()   { return this.group?.stories?.[this.storyIdx] || null; },
    get isLast()  { return this.groupIdx >= this.stories.length - 1 && this.storyIdx >= (this.group?.stories?.length || 1) - 1; },
    get isFirst() { return this.groupIdx === 0 && this.storyIdx === 0; },

    open(gi, si = 0) {
        this.groupIdx = gi; this.storyIdx = si;
        this.isOpen = true;
        this.startTimer();
        document.body.style.overflow = 'hidden';
    },

    close() {
        clearInterval(this._timer);
        this.isOpen = false;
        this.progress = 0;
        document.body.style.overflow = '';
        this.$dispatch('story-closed');
    },

    startTimer() {
        clearInterval(this._timer);
        this.progress = 0;
        const dur = this.story?.type === 'video' ? 15000 : this.duration;
        const step = 50;
        let elapsed = 0;
        this._timer = setInterval(() => {
            if (!this.playing) return;
            elapsed += step;
            this.progress = Math.min(100, (elapsed / dur) * 100);
            if (elapsed >= dur) this.next();
        }, step);
        // Marquer comme vu
        if (this.story?.id) {
            fetch(`/stories/${this.story.id}/view`, {
                method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken },
            }).catch(() => {});
        }
    },

    next() {
        if (this.storyIdx < (this.group?.stories?.length || 1) - 1) {
            this.storyIdx++; this.startTimer();
        } else if (this.groupIdx < this.stories.length - 1) {
            this.groupIdx++; this.storyIdx = 0; this.startTimer();
        } else {
            this.close();
        }
    },

    prev() {
        if (this.storyIdx > 0) { this.storyIdx--; this.startTimer(); }
        else if (this.groupIdx > 0) { this.groupIdx--; this.storyIdx = 0; this.startTimer(); }
    },

    togglePause() {
        this.playing = !this.playing;
    },
}));

/* ─────────────────────────────────────────────────────────────
   LIVEKIT : helpers communs (lives + appels)
   Le SDK est chargé à la demande (chunk séparé) : il n'alourdit pas les autres pages.
───────────────────────────────────────────────────────────── */
const jsonHeaders = () => ({ 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken });

async function postJson(url, body) {
    const r = await fetch(url, { method: 'POST', headers: jsonHeaders(), body: JSON.stringify(body || {}), credentials: 'same-origin' });
    const data = await r.json().catch(() => ({}));
    return { ok: r.ok, status: r.status, data };
}

/** Connexion à une salle LiveKit + gestion des tuiles vidéo/audio dans `stage`. */
async function lkOpen({ url, token, stage, audioHost, onState, onRemote }) {
    const { Room, RoomEvent, Track } = await import('livekit-client');
    const room = new Room({ adaptiveStream: true, dynacast: true });
    const tiles = new Map();

    const tileFor = (participant) => {
        let t = tiles.get(participant.identity);
        if (!t) {
            t = document.createElement('div');
            t.className = 'lk-tile';
            t.dataset.identity = participant.identity;
            const label = document.createElement('span');
            label.className = 'lk-label';
            label.textContent = participant.name || participant.identity;
            t.appendChild(label);
            stage.appendChild(t);
            tiles.set(participant.identity, t);
            onState?.('tiles', tiles.size);
        }
        return t;
    };
    const dropTile = (identity) => { tiles.get(identity)?.remove(); tiles.delete(identity); onState?.('tiles', tiles.size); };

    room.on(RoomEvent.TrackSubscribed, (track, _pub, participant) => {
        if (track.kind === Track.Kind.Video) {
            const el = track.attach(); el.playsInline = true;
            tileFor(participant).prepend(el);
            onRemote?.(participant, true);
        } else if (track.kind === Track.Kind.Audio) {
            audioHost.appendChild(track.attach());
        }
    });
    room.on(RoomEvent.TrackUnsubscribed, (track, _pub, participant) => {
        track.detach().forEach(el => el.remove());
        if (track.kind === Track.Kind.Video) tiles.get(participant.identity)?.querySelector('video')?.remove();
    });
    room.on(RoomEvent.ParticipantConnected, (p) => { onRemote?.(p, true); });
    room.on(RoomEvent.ParticipantDisconnected, (p) => { dropTile(p.identity); onRemote?.(p, false); });
    room.on(RoomEvent.LocalTrackPublished, (pub, participant) => {
        if (pub.track && pub.track.kind === Track.Kind.Video) {
            const el = pub.track.attach(); el.muted = true; el.playsInline = true;
            tileFor(participant).prepend(el);
        }
    });
    room.on(RoomEvent.LocalTrackUnpublished, (pub, participant) => {
        pub.track?.detach().forEach(el => el.remove());
    });
    room.on(RoomEvent.AudioPlaybackStatusChanged, () => onState?.('audio', room.canPlaybackAudio));
    room.on(RoomEvent.Reconnecting, () => onState?.('connection', 'reconnecting'));
    room.on(RoomEvent.Reconnected, () => onState?.('connection', 'connected'));
    room.on(RoomEvent.Disconnected, () => onState?.('connection', 'disconnected'));

    await room.connect(url, token);
    onState?.('connection', 'connected');
    onState?.('audio', room.canPlaybackAudio);
    // Participants déjà présents : leurs pistes arrivent par TrackSubscribed
    room.remoteParticipants.forEach(p => onRemote?.(p, true));
    return room;
}

function lkErrorMessage(e) {
    const n = e?.name || '';
    if (n === 'NotAllowedError' || n === 'PermissionDeniedError') return 'Autorisez la caméra et le micro dans votre navigateur.';
    if (n === 'NotFoundError' || n === 'DevicesNotFoundError') return 'Aucune caméra ou aucun micro détecté.';
    return e?.message || 'Connexion impossible.';
}

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : LIVE (hôte, invités, spectateurs) — LiveKit
───────────────────────────────────────────────────────────── */
Alpine.data('liveRoom', (cfg) => ({
    id: cfg.id, isHost: cfg.isHost, status: cfg.status, ready: cfg.ready,
    role: cfg.isHost ? 'host' : 'viewer', invite: cfg.invite, guests: cfg.guests || [],
    reactions: cfg.reactions || 0, message: '', badges: {}, badgesOpen: false, badgeMsg: '',
    room: null, connection: 'idle', tiles: 0, audioBlocked: false, micOn: true, camOn: true,
    error: '', floating: [], inviting: false,

    async init() {
        this.listen();
        window.addEventListener('pagehide', () => {
            if (this.isHost) return;
            const fd = new FormData(); fd.append('_token', window.csrfToken);
            navigator.sendBeacon(`/live/${this.id}/leave`, fd);
        });
        if (this.status === 'live' && this.ready) await this.connect();
    },

    listen() {
        if (!window.Echo) return;
        window.Echo.private(`live.${this.id}`)
            .listen('.LiveMessage', (e) => this.addMessage(e.message))
            .listen('.LiveReaction', (e) => {
                const emoji = { like: '👍', love: '❤️', haha: '😂', wow: '😮', sad: '😢', angry: '😡' }[e.type] || '❤️';
                this.reactions++;
                const f = { id: Date.now() + Math.random(), emoji, x: 10 + Math.random() * 80 };
                this.floating.push(f);
                setTimeout(() => { this.floating = this.floating.filter(x => x.id !== f.id); }, 2200);
            })
            .listen('.LiveState', async (e) => {
                if (e.change === 'ended') { this.status = 'ended'; await this.disconnect(); }
                else if (e.change === 'started') { this.status = 'live'; if (this.ready && !this.room) await this.connect(); }
                else if (e.change === 'guest_joined') {
                    if (!this.guests.find(g => g.id === e.user_id)) this.guests.push({ id: e.user_id, name: e.user_name, status: 'joined' });
                    else this.guests.find(g => g.id === e.user_id).status = 'joined';
                } else if (e.change === 'guest_left') {
                    this.guests = this.guests.filter(g => g.id !== e.user_id);
                    // L'invité retiré par l'hôte repasse en spectateur
                    if (e.user_id == window.authUserId && this.role === 'guest') { this.role = 'viewer'; await this.reconnect(); }
                }
            });
    },

    async connect() {
        if (this.room || !this.ready) return;
        this.error = ''; this.connection = 'connecting';
        const { ok, data } = await postJson(`/live/${this.id}/token`);
        if (!ok) { this.connection = 'idle'; this.error = data.message || 'Impossible de rejoindre le live.'; return; }
        this.role = data.role;
        try {
            this.room = await lkOpen({
                url: data.url, token: data.token, stage: this.$refs.stage, audioHost: this.$refs.audio,
                onState: (k, v) => { if (k === 'tiles') this.tiles = v; if (k === 'connection') this.connection = v; if (k === 'audio') this.audioBlocked = !v; },
            });
            if (data.role !== 'viewer') await this.startPublishing();
        } catch (e) {
            this.error = lkErrorMessage(e);
            await this.disconnect();
        }
    },

    async startPublishing() {
        try {
            await this.room.localParticipant.setMicrophoneEnabled(true);
            await this.room.localParticipant.setCameraEnabled(true);
            this.micOn = true; this.camOn = true;
        } catch (e) { this.error = lkErrorMessage(e); }
    },

    async disconnect() {
        const r = this.room; this.room = null;
        if (r) { try { await r.disconnect(); } catch {} }
        if (this.$refs.stage) this.$refs.stage.querySelectorAll('.lk-tile').forEach(t => t.remove());
        this.tiles = 0; this.connection = 'idle';
    },
    async reconnect() { await this.disconnect(); await this.connect(); },
    enableAudio() { this.room?.startAudio(); this.audioBlocked = false; },

    async toggleMic() { this.micOn = !this.micOn; await this.room?.localParticipant.setMicrophoneEnabled(this.micOn); },
    async toggleCam() { this.camOn = !this.camOn; await this.room?.localParticipant.setCameraEnabled(this.camOn); },

    addMessage(m) {
        document.getElementById('chat-empty')?.remove();
        const el = document.createElement('div'); el.className = 'live-chat-msg text-sm';
        el.innerHTML = '<b></b> <span></span>';
        el.querySelector('b').textContent = m.user?.first_name || '';
        el.querySelector('span').textContent = m.content;
        const list = document.getElementById('live-chat'); list.appendChild(el); list.scrollTop = list.scrollHeight;
        while (list.children.length > 200) list.firstChild.remove();
    },
    async send() {
        const txt = this.message.trim(); if (!txt) return; this.message = '';
        const { ok, data } = await postJson(`/live/${this.id}/message`, { message: txt });
        if (ok) this.addMessage(data); else window.toast?.(data.message || 'Message non envoyé', 'error');
    },
    async react(type) { const { ok } = await postJson(`/live/${this.id}/react`, { type }); if (ok) { this.reactions++; this.floating.push({ id: Date.now(), emoji: '❤️', x: 50 }); setTimeout(() => this.floating.shift(), 2200); } },

    async loadBadges() { this.badgesOpen = true; const r = await fetch('/live/badges', { headers: { Accept: 'application/json' } }); if (r.ok) this.badges = await r.json(); },
    async buy(type) {
        const { ok, data } = await postJson(`/live/${this.id}/badges`, { badge_type: type, quantity: 1 });
        this.badgeMsg = ok ? 'Badge envoyé. Nouveau solde : ' + data.balance + ' XOF' : (data.message || 'Solde insuffisant.');
    },

    async start() { const { ok, data } = await postJson(`/live/${this.id}/start`); if (ok) { this.status = 'live'; await this.connect(); } else this.error = data.message || 'Démarrage impossible.'; },
    async end() {
        if (!window.confirm('Terminer ce live ?')) return;
        await postJson(`/live/${this.id}/end`);
        await this.disconnect();
        window.location.href = '/live';
    },

    async inviteFriend(userId, name) {
        if (!userId) return;
        const { ok, data } = await postJson(`/live/${this.id}/invite`, { user_id: Number(userId) });
        if (ok) { if (!this.guests.find(g => g.id == userId)) this.guests.push({ id: Number(userId), name, status: 'invited' }); window.toast?.('Invitation envoyée', 'success'); }
        else window.toast?.(data.message || 'Invitation impossible', 'error');
    },
    async removeGuest(userId) {
        const { ok } = await postJson(`/live/${this.id}/guests/${userId}/remove`);
        if (ok) this.guests = this.guests.filter(g => g.id !== userId);
    },
    async acceptInvite() {
        const { ok, data } = await postJson(`/live/${this.id}/guest/accept`);
        if (!ok) { this.error = data.message || 'Invitation expirée.'; return; }
        this.invite = { status: 'joined' };
        await this.reconnect(); // nouveau jeton avec le droit de publier
    },
    async declineInvite() {
        await postJson(`/live/${this.id}/guest/decline`);
        const wasGuest = this.role === 'guest';
        this.invite = null;
        if (wasGuest) { this.role = 'viewer'; await this.reconnect(); }
    },
    async leaveStage() { await this.declineInvite(); },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : PAGE D'APPEL (1:1, groupe, salon ouvert) — LiveKit
───────────────────────────────────────────────────────────── */
Alpine.data('callRoom', (cfg) => ({
    id: cfg.id, type: cfg.type, roomToken: cfg.roomToken, status: 'connecting', error: '',
    room: null, muted: false, videoOff: false, sharing: false, duration: 0, _timer: null, remote: 0, audioBlocked: false,

    async init() {
        if (window.Echo && window.authUserId) {
            window.Echo.private(`user.${window.authUserId}`).listen('.CallStatusChanged', async (e) => {
                if (e.call_id !== this.id) return;
                if (['ended', 'missed', 'declined'].includes(e.status)) await this.finish(e.status);
                else if (e.status === 'active' && this.status === 'ringing') this.status = 'active';
            });
        }
        window.addEventListener('pagehide', () => {
            const fd = new FormData(); fd.append('_token', window.csrfToken);
            navigator.sendBeacon(`/calls/${this.id}/end`, fd);
        });
        await this.connect();
    },

    async connect() {
        const { ok, data } = await postJson(`/calls/${this.id}/token`, this.roomToken ? { room: this.roomToken } : {});
        if (!ok) { this.status = 'error'; this.error = data.message || 'Impossible de rejoindre l\'appel.'; return; }
        try {
            this.room = await lkOpen({
                url: data.url, token: data.token, stage: this.$refs.stage, audioHost: this.$refs.audio,
                onState: (k, v) => { if (k === 'audio') this.audioBlocked = !v; if (k === 'connection' && v === 'disconnected' && this.status !== 'ended') this.finish('ended'); },
                onRemote: () => { this.remote = this.room ? this.room.remoteParticipants.size : 0; this.refreshStatus(); },
            });
            await this.room.localParticipant.setMicrophoneEnabled(true);
            if (this.type === 'video') await this.room.localParticipant.setCameraEnabled(true); else this.videoOff = true;
            this.remote = this.room.remoteParticipants.size;
            this.status = this.remote > 0 ? 'active' : 'ringing';
            this.refreshStatus();
        } catch (e) {
            this.status = 'error'; this.error = lkErrorMessage(e);
            await this.room?.disconnect().catch(() => {});
        }
    },

    refreshStatus() {
        if (this.remote > 0 && this.status !== 'ended') {
            this.status = 'active';
            if (!this._timer) this._timer = setInterval(() => this.duration++, 1000);
        }
    },

    async toggleMute() { this.muted = !this.muted; await this.room?.localParticipant.setMicrophoneEnabled(!this.muted); },
    async toggleVideo() { this.videoOff = !this.videoOff; await this.room?.localParticipant.setCameraEnabled(!this.videoOff); },
    async shareScreen() {
        try { this.sharing = !this.sharing; await this.room?.localParticipant.setScreenShareEnabled(this.sharing); }
        catch { this.sharing = false; }
    },
    enableAudio() { this.room?.startAudio(); this.audioBlocked = false; },

    async finish(reason) {
        clearInterval(this._timer); this._timer = null;
        const r = this.room; this.room = null;
        this.status = 'ended'; this.endReason = reason;
        if (r) { try { await r.disconnect(); } catch {} }
    },
    async hangup() {
        const was = this.status;
        await postJson(`/calls/${this.id}/end`);
        await this.finish('ended');
    },

    get durationFormatted() {
        const m = Math.floor(this.duration / 60), s = this.duration % 60;
        return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
    },
    get statusLabel() {
        return { connecting: 'Connexion…', ringing: 'Ça sonne…', active: 'En communication ' + this.durationFormatted, ended: 'Appel terminé', error: 'Erreur' }[this.status] || '';
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : GESTIONNAIRE D'APPELS (global) — appel entrant + lancement
───────────────────────────────────────────────────────────── */
Alpine.data('callManager', () => ({
    incoming: null, _ringTimer: null, _audio: null, _dismiss: null,

    init() {
        if (!window.Echo || !window.authUserId) return;
        window.Echo.private(`user.${window.authUserId}`)
            .listen('.CallStarted', (e) => this.ring(e.call))
            .listen('.CallStatusChanged', (e) => { if (this.incoming && this.incoming.id === e.call_id && e.status !== 'ringing') this.stop(); });
    },

    ring(call) {
        this.incoming = call;
        this.beep();
        this._ringTimer = setInterval(() => this.beep(), 2000);
        this._dismiss = setTimeout(() => this.stop(), 45000);
    },
    stop() {
        this.incoming = null;
        clearInterval(this._ringTimer); clearTimeout(this._dismiss);
        try { this._audio?.close(); } catch {} this._audio = null;
    },
    beep() {
        try {
            this._audio = this._audio || new (window.AudioContext || window.webkitAudioContext)();
            const o = this._audio.createOscillator(), g = this._audio.createGain();
            o.frequency.value = 440; g.gain.value = 0.08;
            o.connect(g); g.connect(this._audio.destination);
            o.start(); o.stop(this._audio.currentTime + 0.6);
        } catch { /* le navigateur bloque le son avant tout geste : la fenêtre reste visible */ }
    },
    async accept() {
        const id = this.incoming.id;
        const { ok, data } = await postJson(`/calls/${id}/join`);
        this.stop();
        if (ok) window.location.href = data.url; else window.toast?.(data.message || 'Appel terminé', 'error');
    },
    async decline() {
        const id = this.incoming.id; this.stop();
        await postJson(`/calls/${id}/decline`);
    },
    async start(detail) {
        const { ok, data } = await postJson('/calls', { conversation_id: detail.conversation_id, type: detail.type });
        if (ok) window.location.href = data.url; else window.toast?.(data.message || 'Appel impossible', 'error');
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : MARKETPLACE FILTER
───────────────────────────────────────────────────────────── */
Alpine.data('marketplaceFilter', () => ({
    category: '',
    minPrice: '',
    maxPrice: '',
    condition:'',
    location: '',
    loading:  false,

    async apply() {
        this.loading = true;
        const params = new URLSearchParams(Object.fromEntries(
            Object.entries({ category:this.category, min_price:this.minPrice, max_price:this.maxPrice, condition:this.condition, location:this.location })
                  .filter(([,v]) => v !== '')
        ));
        window.location = `/marketplace?${params}`;
    },

    reset() { this.category=''; this.minPrice=''; this.maxPrice=''; this.condition=''; this.location=''; },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : POLL VOTE
───────────────────────────────────────────────────────────── */
Alpine.data('pollVote', (pollId, options, myVotes, multiple) => ({
    pollId,
    options:   options || [],
    mine:      Array.isArray(myVotes) ? myVotes : (myVotes ? [myVotes] : []),
    multiple:  !!multiple,
    loading:   false,

    get voted() { return this.mine.length > 0; },
    get totalVotes() { return this.options.reduce((a,o) => a + (o.votes_count||0), 0); },
    pct(o) { return this.totalVotes ? Math.round((o.votes_count||0)/this.totalVotes*100) : 0; },

    async vote(optId) {
        if (this.loading || (this.voted && !this.multiple)) return;
        this.loading = true;
        try {
            const r = await fetch(`/polls/${pollId}/vote`, {
                method: 'POST',
                headers: { 'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                body: JSON.stringify({ option_id: optId }),
            });
            const d = await r.json();
            if (!r.ok) { window.toast?.(d.message || 'Vote impossible', 'error'); }
            else { this.options = d.options; this.mine = d.my_votes || []; }
        } catch { window.toast?.('Réseau indisponible', 'error'); }
        this.loading = false;
    },
}));

/* ─────────────────────────────────────────────────────────────
   UTILITAIRE : TOAST
───────────────────────────────────────────────────────────── */
/* Appel JSON générique (CSRF inclus) : renvoie les données ou lève une erreur affichée en toast. */
window.act = async function(url, method = 'POST', body = null, opts = {}) {
    const r = await fetch(url, {
        method,
        headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? JSON.stringify(body) : null,
    });
    let data = null;
    try { data = await r.json(); } catch (e) { /* réponse vide */ }
    if (!r.ok) {
        const msg = data?.message || (data?.errors ? Object.values(data.errors).flat()[0] : null) || 'Action impossible';
        if (!opts.silent) window.toast?.(msg, 'error');
        const err = new Error(msg);
        err.handled = true;   // déjà signalée à l'utilisateur par un toast : pas de bruit dans la console
        err.status = r.status;
        throw err;
    }
    return data;
};
window.addEventListener('unhandledrejection', (e) => { if (e.reason && e.reason.handled) e.preventDefault(); });

/* Signalement générique (profil, page, groupe, événement, annonce…) : petite boîte de dialogue sans dépendance. */
window.reportContent = function(type, id) {
    const reasons = { spam:'Spam ou contenu indésirable', nudity:'Nudité ou activité sexuelle', violence:'Violence ou automutilation', hate_speech:'Discours haineux', false_information:'Fausses informations', scam:'Arnaque ou fraude', harassment:'Harcèlement', suicide:'Suicide ou automutilation', other:'Autre raison' };
    const wrap = document.createElement('div');
    wrap.className = 'modal-backdrop';
    wrap.innerHTML = '<div class="modal modal-sm p-5"><h3 class="font-bold text-lg mb-3">🚩 Signaler</h3><div class="space-y-1" data-reasons></div><textarea class="input mt-3 text-sm" rows="2" maxlength="1000" placeholder="Précisions (facultatif)"></textarea><button class="btn btn-ghost btn-full mt-3" data-cancel>Annuler</button></div>';
    const list = wrap.querySelector('[data-reasons]');
    Object.entries(reasons).forEach(([k, label]) => {
        const b = document.createElement('button');
        b.className = 'w-full text-left p-2.5 rounded-lg hover:bg-hover transition text-sm';
        b.textContent = label;
        b.onclick = async () => {
            try {
                await window.act('/reports', 'POST', { reportable_type: type, reportable_id: id, reason: k, description: wrap.querySelector('textarea').value || null });
                window.toast('Merci pour votre signalement', 'success');
            } catch (e) { /* toast déjà affiché */ }
            wrap.remove();
        };
        list.appendChild(b);
    });
    wrap.querySelector('[data-cancel]').onclick = () => wrap.remove();
    wrap.addEventListener('click', e => { if (e.target === wrap) wrap.remove(); });
    document.body.appendChild(wrap);
};

window.toast = function(message, type = 'info', url = null) {
    const icons = { success:'✅', error:'❌', warning:'⚠️', info:'ℹ️' };
    const container = document.getElementById('toast-container');
    if (!container) return;

    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.innerHTML = `
        <span class="toast-icon">${icons[type]||icons.info}</span>
        <div class="flex-1 min-w-0">
            <p class="toast-msg truncate-2">${message}</p>
        </div>
        <button class="toast-close" onclick="this.closest('.toast').remove()">✕</button>
    `;
    if (url) el.style.cursor = 'pointer', el.onclick = () => window.location = url;

    container.appendChild(el);
    setTimeout(() => { el.classList.add('removing'); setTimeout(() => el.remove(), 300); }, 4500);
};

/* ─────────────────────────────────────────────────────────────
   UTILITAIRE : TRADUCTIONS
───────────────────────────────────────────────────────────── */
window.translations = window.translations || {};
window.t = (key) => window.translations[key] || key;

/* ─────────────────────────────────────────────────────────────
   UTILITAIRE : CSRF TOKEN
───────────────────────────────────────────────────────────── */
window.csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
window.authUserId   = document.querySelector('meta[name="auth-user-id"]')?.content || null;
window.authUserName = document.querySelector('meta[name="auth-user-name"]')?.content || '';

/* ─────────────────────────────────────────────────────────────
   ECHO / WEBSOCKET
───────────────────────────────────────────────────────────── */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
window.Pusher = Pusher;

// La configuration vient du serveur (balise <meta name="reverb">) et non de
// import.meta.env : le temps reel s'active en changeant le .env, sans avoir a
// recompiler l'interface avec Node.js.
const reverbMeta = document.head.querySelector('meta[name="reverb"]');
if (reverbMeta && reverbMeta.dataset.key) {
    window.Echo = new Echo({
        broadcaster:      'reverb',
        key:              reverbMeta.dataset.key,
        wsHost:           reverbMeta.dataset.host || window.location.hostname,
        wsPort:           Number(reverbMeta.dataset.port) || 8080,
        wssPort:          Number(reverbMeta.dataset.port) || 443,
        forceTLS:         (reverbMeta.dataset.scheme || 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
        disableStats:     true,
    });
}

/* ─────────────────────────────────────────────────────────────
   VITE CONFIG / PREFETCH
───────────────────────────────────────────────────────────── */
// Prefetch les routes probables
if ('requestIdleCallback' in window) {
    requestIdleCallback(() => {
        ['/', '/notifications', '/messages'].forEach(url => {
            const link = document.createElement('link');
            link.rel  = 'prefetch'; link.href = url;
            document.head.appendChild(link);
        });
    });
}

/* ─────────────────────────────────────────────────────────────
   LANCEMENT ALPINE
───────────────────────────────────────────────────────────── */
// window.Alpine doit exister AVANT start() : les scripts de page enregistrent leurs composants sur « alpine:init »
window.Alpine = Alpine;
Alpine.start();
