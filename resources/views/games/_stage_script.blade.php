{{-- Composant Alpine de la scène de jeu. Attend $game, $backUrl ; optionnel $room, $isHost --}}
<script>
function arcadeStage(cfg) {
    return {
        playing: false, ended: false, result: null, official: '', muted: false, err: '', mode: 'solo', game: null, opts: null, backUrl: cfg.backUrl,
        async start(opts) {
            this.err = ''; this.ended = false; this.result = null; this.official = ''; this.opts = opts; this.mode = opts.mode; this.playing = true;
            await this.$nextTick();
            try {
                const m = await window.loadArcade();
                this.game = m.startGame({ canvas: this.$refs.cv, game: cfg.game, myName: cfg.me, sound: !this.muted, ...opts, onFinish: (r) => this.finish(r) });
            } catch (e) { this.err = e.message || 'Impossible de lancer le jeu.'; this.playing = false; }
        },
        toggleSound() { this.muted = !this.muted; this.game?.setSound(!this.muted); },
        again() { this.game?.destroy(); this.game = null; this.start(this.opts); },
        quit() {
            if (this.mode === 'multi' && !this.ended && cfg.roomId) {
                const f = new FormData(); f.append('_token', window.csrfToken); f.append('quit', '1');
                try { navigator.sendBeacon(`/games/rooms/${cfg.roomId}/result`, f); } catch {}
            }
            this.game?.destroy(); this.game = null; this.playing = false;
            if (this.mode === 'multi') window.location = this.backUrl;
        },
        async finish(r) {
            const gagne = cfg.game === 'race' ? r.rank === 1 : r.won;
            if (cfg.game === 'race') {
                this.result = { icon: r.rank === 1 ? '🏆' : '🏁', title: r.rank === 1 ? 'Victoire !' : `${r.rank}${r.rank === 1 ? 'er' : 'e'} sur ${r.total}`,
                    line: 'Ton temps : ' + this.fmt(r.time_ms) + (r.opponentMs ? ' · ami : ' + this.fmt(r.opponentMs) : '') };
            } else {
                this.result = { icon: r.won ? '🏆' : r.draw ? '🤝' : '😤', title: r.won ? 'Victoire !' : r.draw ? 'Match nul' : 'Défaite', line: `${r.goals_for} - ${r.goals_against}` };
            }
            this.ended = true;
            if (this.mode === 'multi' && cfg.roomId) {
                const body = cfg.game === 'race' ? { time_ms: Math.max(1000, r.time_ms) } : { goals_for: r.goals_for, goals_against: r.goals_against };
                try {
                    let d = await window.act(`/games/rooms/${cfg.roomId}/result`, 'POST', body);
                    for (let i = 0; i < 20 && d.status !== 'finished'; i++) { await new Promise((ok) => setTimeout(ok, 3000)); d = await window.act(`/games/rooms/${cfg.roomId}/status`, 'GET'); }
                    this.official = d.status === 'finished' ? (d.winner_id ? (d.winner_id === cfg.userId ? '✅ Victoire enregistrée' : '❌ Défaite enregistrée') : '🤝 Égalité enregistrée') : '';
                } catch {}
            }
        },
        fmt(ms) { const m = Math.floor(ms / 60000), s = Math.floor(ms / 1000) % 60, c = Math.floor(ms / 10) % 100; return `${m}:${String(s).padStart(2, '0')}.${String(c).padStart(2, '0')}`; },
    };
}
</script>
