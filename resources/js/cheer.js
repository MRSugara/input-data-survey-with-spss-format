// Efek penyemangat untuk layar input: konfeti dan bunyi singkat. Semuanya berjalan di
// browser saja dan tidak pernah menahan ketikan (kanvas tidak menerima klik maupun fokus).

const COLORS = ['#0f766e', '#f59e0b', '#e11d48', '#6366f1', '#22c55e', '#f97316'];

const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

/**
 * @param {'small'|'big'|'finale'} size
 */
export function confetti(size = 'small') {
    if (reducedMotion()) return;

    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    const ratio = window.devicePixelRatio || 1;
    const width = window.innerWidth;
    const height = window.innerHeight;

    canvas.width = width * ratio;
    canvas.height = height * ratio;
    canvas.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;pointer-events:none;z-index:50';
    canvas.setAttribute('aria-hidden', 'true');
    ctx.scale(ratio, ratio);
    document.body.appendChild(canvas);

    const count = { small: 45, big: 140, finale: 320 }[size];
    const lifetime = { small: 1100, big: 2200, finale: 4200 }[size];
    // Letupan kecil keluar dari tengah atas; perayaan besar menghujani seluruh lebar layar.
    const pieces = Array.from({ length: count }, () => {
        const rain = size !== 'small';
        const angle = rain ? Math.PI / 2 + (Math.random() - 0.5) * 0.9 : Math.random() * Math.PI * 2;
        const speed = rain ? 2 + Math.random() * 5 : 3 + Math.random() * 7;

        return {
            x: rain ? Math.random() * width : width / 2,
            y: rain ? -20 - Math.random() * height * 0.4 : 150,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed - (rain ? 0 : 3),
            size: 5 + Math.random() * 6,
            spin: Math.random() * Math.PI,
            spinSpeed: (Math.random() - 0.5) * 0.4,
            color: COLORS[Math.floor(Math.random() * COLORS.length)],
        };
    });

    const started = performance.now();

    const frame = (now) => {
        const age = now - started;

        ctx.clearRect(0, 0, width, height);
        ctx.globalAlpha = Math.max(0, Math.min(1, (lifetime - age) / 500));

        for (const piece of pieces) {
            piece.vy += 0.18;
            piece.vx *= 0.99;
            piece.x += piece.vx;
            piece.y += piece.vy;
            piece.spin += piece.spinSpeed;

            ctx.save();
            ctx.translate(piece.x, piece.y);
            ctx.rotate(piece.spin);
            ctx.fillStyle = piece.color;
            ctx.fillRect(-piece.size / 2, -piece.size / 4, piece.size, piece.size / 2);
            ctx.restore();
        }

        age < lifetime ? requestAnimationFrame(frame) : canvas.remove();
    };

    requestAnimationFrame(frame);
}

let audio = null;

function tone(frequency, { type = 'sine', volume = 0.06, length = 0.28, delay = 0 } = {}) {
    try {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();

        const start = audio.currentTime + delay;
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();

        oscillator.type = type;
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(volume, start + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
        oscillator.connect(gain).connect(audio.destination);
        oscillator.start(start);
        oscillator.stop(start + length + 0.02);
    } catch (e) {
        // Audio tidak tersedia atau diblokir browser; input tetap jalan tanpa bunyi.
    }
}

/**
 * @param {'save'|'record'|'milestone'|'finale'} kind
 */
export function chime(kind = 'save') {
    const notes = {
        save: [659.25, 880],
        record: [659.25, 880, 1174.66],
        milestone: [523.25, 659.25, 783.99, 1046.5],
        finale: [523.25, 659.25, 783.99, 1046.5, 1318.51, 1567.98],
    }[kind];

    notes.forEach((frequency, i) => tone(frequency, { delay: i * 0.09 }));
}

// "Gundul-Gundul Pacul" (lagu dolanan Jawa) dalam notasi angka, do = C. Tiap jawaban
// membunyikan satu nada berikutnya, jadi lagunya berjalan mengikuti tempo ketikan.
const PITCH = { 1: 261.63, 3: 329.63, 4: 349.23, 5: 392.0, 7: 493.88, 8: 523.25 };
const MELODY = [
    1, 3, 1, 3, 4, 5, 5, 7, 8, 7, 8, 7, 5,
    1, 3, 1, 3, 4, 5, 5, 7, 8, 7, 8, 7, 5,
    1, 3, 5, 4, 4, 5, 4, 3, 1, 4, 3, 1,
];
let melodyAt = 0;

export function melodyNote() {
    tone(PITCH[MELODY[melodyAt++ % MELODY.length]], { type: 'triangle', volume: 0.07, length: 0.4 });
}

export function thud() {
    tone(150, { volume: 0.07, length: 0.14 });
}

const PRAISE = [
    'Mantap!',
    'Satu lagi beres.',
    'Lanjut!',
    'Rapi.',
    'Ritmenya dapat.',
    'Gas terus!',
    'Cakep.',
    'Tinggal jalan.',
    'Makin dekat ke garis finis.',
    'Kerja bagus.',
];

export const randomPraise = () => PRAISE[Math.floor(Math.random() * PRAISE.length)];

export const formatDuration = (seconds) => {
    const total = Math.max(0, Math.round(seconds));

    if (total < 60) return `${total} dtk`;

    const minutes = Math.floor(total / 60);
    const rest = total % 60;

    return rest === 0 ? `${minutes} mnt` : `${minutes} mnt ${rest} dtk`;
};

export const formatEta = (seconds) => {
    const minutes = Math.round(seconds / 60);

    if (minutes < 1) return 'kurang dari 1 menit';
    if (minutes < 60) return `± ${minutes} menit`;

    const hours = Math.floor(minutes / 60);
    const rest = Math.round((minutes % 60) / 5) * 5;

    return rest === 0 || rest === 60 ? `± ${hours + (rest === 60 ? 1 : 0)} jam` : `± ${hours} jam ${rest} menit`;
};

export const median = (values) => {
    if (values.length === 0) return null;

    const sorted = [...values].sort((a, b) => a - b);
    const middle = Math.floor(sorted.length / 2);

    return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
};
