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
        this.pollOptions=['','']; this.tab='text'; this.loading=false;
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
        this.pressTimer = setTimeout(() => { this.showBar = true; }, 400);
    },
    endPress() { clearTimeout(this.pressTimer); },

    quickReact() {
        clearTimeout(this.pressTimer);
        if (this.showBar) { this.showBar = false; return; }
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
            const d = await r.json();
            this.counts = d;
        } catch { this.myReaction = prev; }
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
   COMPOSANT : LIVE STREAM
───────────────────────────────────────────────────────────── */
Alpine.data('liveStream', (liveId) => ({
    messages:     [],
    message:      '',
    viewers:      0,
    reactions:    { like:0, love:0, haha:0, wow:0 },
    floatingReacs:[],

    async init() {
        if (!window.Echo) return;
        window.Echo.channel(`live.${liveId}`)
            .listen('.LiveMessageEvent', (e) => {
                this.messages.push(e.message);
                if (this.messages.length > 100) this.messages.shift();
                this.$nextTick(() => {
                    const el = this.$refs.chatList;
                    if (el) el.scrollTop = el.scrollHeight;
                });
            })
            .listen('.LiveReactionEvent', (e) => {
                this.reactions[e.type] = (this.reactions[e.type]||0) + 1;
                this.floatingReacs.push({ id: Date.now(), emoji: e.emoji });
                setTimeout(() => this.floatingReacs.shift(), 1600);
            });
    },

    async sendMessage() {
        if (!this.message.trim()) return;
        await fetch(`/live/${liveId}/message`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
            body: JSON.stringify({ content: this.message }),
        });
        this.message = '';
    },

    async sendReaction(type) {
        const emojis = { like:'👍', love:'❤️', haha:'😂', wow:'😮' };
        await fetch(`/live/${liveId}/react`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
            body: JSON.stringify({ type }),
        });
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : WEBRTC CALL
───────────────────────────────────────────────────────────── */
Alpine.data('webrtcCall', (callId, callType) => ({
    localStream:    null,
    remoteStream:   null,
    pc:             null,
    muted:          false,
    videoOff:       false,
    sharing:        false,
    status:         'connecting',
    duration:       0,
    _durationTimer: null,

    async init() {
        const constraints = {
            audio: true,
            video: callType === 'video' ? { width:{ideal:1280}, height:{ideal:720}, facingMode:'user' } : false,
        };
        try {
            this.localStream = await navigator.mediaDevices.getUserMedia(constraints);
            if (this.$refs.localVideo) this.$refs.localVideo.srcObject = this.localStream;
            await this.setupPeer();
        } catch (err) {
            window.toast('Impossible d\'accéder à la caméra/micro', 'error');
        }
    },

    async setupPeer() {
        this.pc = new RTCPeerConnection({
            iceServers: [
                { urls: 'stun:stun.l.google.com:19302' },
                { urls: 'stun:stun1.l.google.com:19302' },
            ]
        });
        this.localStream?.getTracks().forEach(t => this.pc.addTrack(t, this.localStream));
        this.pc.ontrack = (e) => {
            this.remoteStream = e.streams[0];
            if (this.$refs.remoteVideo) this.$refs.remoteVideo.srcObject = this.remoteStream;
            this.status = 'connected';
            this._durationTimer = setInterval(() => this.duration++, 1000);
        };
        this.pc.onicecandidate = (e) => {
            if (e.candidate && window.Echo) {
                window.Echo.private(`call.${callId}`).whisper('ice-candidate', { candidate: e.candidate });
            }
        };
        if (window.Echo) {
            window.Echo.private(`call.${callId}`)
                .listenForWhisper('offer',         async (d) => { await this.pc.setRemoteDescription(d.offer);  const ans = await this.pc.createAnswer(); await this.pc.setLocalDescription(ans); window.Echo.private(`call.${callId}`).whisper('answer', { answer: ans }); })
                .listenForWhisper('answer',        async (d) => { await this.pc.setRemoteDescription(d.answer); })
                .listenForWhisper('ice-candidate', async (d) => { try { await this.pc.addIceCandidate(d.candidate); } catch {} });
        }
        const offer = await this.pc.createOffer();
        await this.pc.setLocalDescription(offer);
        if (window.Echo) window.Echo.private(`call.${callId}`).whisper('offer', { offer });
    },

    toggleMute()  { this.muted = !this.muted; this.localStream?.getAudioTracks().forEach(t => t.enabled = !this.muted); },
    toggleVideo() { this.videoOff = !this.videoOff; this.localStream?.getVideoTracks().forEach(t => t.enabled = !this.videoOff); },

    async shareScreen() {
        if (this.sharing) {
            this.sharing = false;
            this.localStream?.getVideoTracks().forEach(t => { this.pc.getSenders().find(s => s.track?.kind==='video')?.replaceTrack(t); });
        } else {
            const screen = await navigator.mediaDevices.getDisplayMedia({ video: true }).catch(() => null);
            if (!screen) return;
            this.sharing = true;
            this.pc.getSenders().find(s => s.track?.kind==='video')?.replaceTrack(screen.getVideoTracks()[0]);
        }
    },

    end() {
        clearInterval(this._durationTimer);
        this.localStream?.getTracks().forEach(t => t.stop());
        this.pc?.close();
        fetch(`/calls/${callId}/end`, { method:'POST', headers:{'X-CSRF-TOKEN':window.csrfToken} });
        window.location = '/';
    },

    get durationFormatted() {
        const m = Math.floor(this.duration/60), s = this.duration%60;
        return `${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`;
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
Alpine.data('pollVote', (pollId, options, userVoted) => ({
    pollId,
    options:   options || [],
    voted:     userVoted || null,
    loading:   false,

    get totalVotes() { return this.options.reduce((a,o) => a + (o.votes_count||0), 0); },
    pct(o) { return this.totalVotes ? Math.round((o.votes_count||0)/this.totalVotes*100) : 0; },

    async vote(optId) {
        if (this.voted) return;
        this.loading = true;
        try {
            const r = await fetch(`/polls/${pollId}/vote`, {
                method: 'POST',
                headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                body: JSON.stringify({ option_id: optId }),
            });
            const d = await r.json();
            this.options = d.options;
            this.voted   = optId;
        } catch {}
        this.loading = false;
    },
}));

/* ─────────────────────────────────────────────────────────────
   UTILITAIRE : TOAST
───────────────────────────────────────────────────────────── */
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
Alpine.start();
window.Alpine = Alpine;
