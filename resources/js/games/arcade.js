/* Point d'entrée des jeux d'arcade (chargé à la demande depuis la page d'un jeu).
   Mode « solo » : contre l'ordinateur. Mode « multi » : les deux navigateurs échangent leurs données par le canal privé de la salle. */
import { startRace } from './race.js';
import { startFootball } from './football.js';
import { sound } from './gamekit.js';

export function startGame(cfg) {
    let net = null, channel = null;
    if (cfg.mode === 'multi') {
        if (!window.Echo) throw new Error(trad("Connexion temps réel indisponible : impossible de jouer à deux pour l'instant."));
        channel = window.Echo.private('game.' + cfg.roomId);
        net = {
            isHost: !!cfg.isHost,
            send: (type, data) => { try { channel.whisper(type, data); } catch { /* canal pas encore prêt : l'échange suivant passera */ } },
            on: (type, fn) => channel.listenForWhisper(type, fn),
        };
    }
    sound.on = cfg.sound !== false;
    const common = { canvas: cfg.canvas, net, myName: cfg.myName, opName: cfg.opName, difficulty: cfg.difficulty, onFinish: cfg.onFinish, auto: !!cfg.auto };
    const game = cfg.game === 'race' ? startRace({ ...common, laps: cfg.laps }) : startFootball({ ...common, minutes: cfg.minutes });
    return {
        setSound(on) { sound.on = !!on; },
        destroy() {
            game.destroy();
            if (channel) { try { window.Echo.leave('game.' + cfg.roomId); } catch {} }
        },
    };
}
