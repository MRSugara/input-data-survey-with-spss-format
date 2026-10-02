// Progres input digambarkan sebagai pendakian Semeru: tiap responden tersimpan memajukan
// pendaki di jalur, dan tiap seperempat jalan adalah satu pos. Koordinat memakai viewBox
// 800 x 200 milik SVG di layar input.

export const TRAIL = [
    [40, 172], [110, 166], [170, 158], [225, 150], [290, 152], [350, 146], [410, 138],
    [455, 124], [500, 112], [535, 98], [565, 84], [590, 72], [615, 58], [650, 38],
];

export const CAMPS = [
    { mark: 0, name: 'Ranu Pani', altitude: 2100 },
    { mark: 25, name: 'Ranu Kumbolo', altitude: 2400 },
    { mark: 50, name: 'Kalimati', altitude: 2700 },
    { mark: 75, name: 'Arcopodo', altitude: 2900 },
    { mark: 100, name: 'Mahameru', altitude: 3676 },
];

const segments = TRAIL.slice(1).map(([x, y], i) => Math.hypot(x - TRAIL[i][0], y - TRAIL[i][1]));
const totalLength = segments.reduce((sum, length) => sum + length, 0);

export const trailPath = TRAIL.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x} ${y}`).join(' ');

export function pointAt(percent) {
    let remaining = (Math.max(0, Math.min(100, percent)) / 100) * totalLength;

    for (let i = 0; i < segments.length; i++) {
        if (remaining <= segments[i]) {
            const ratio = segments[i] === 0 ? 0 : remaining / segments[i];

            return {
                x: TRAIL[i][0] + (TRAIL[i + 1][0] - TRAIL[i][0]) * ratio,
                y: TRAIL[i][1] + (TRAIL[i + 1][1] - TRAIL[i][1]) * ratio,
            };
        }

        remaining -= segments[i];
    }

    const [x, y] = TRAIL[TRAIL.length - 1];

    return { x, y };
}

export function altitudeAt(percent) {
    const clamped = Math.max(0, Math.min(100, percent));
    const upper = CAMPS.find((camp) => camp.mark >= clamped);
    const lower = [...CAMPS].reverse().find((camp) => camp.mark <= clamped);

    if (upper.mark === lower.mark) return upper.altitude;

    return lower.altitude + ((upper.altitude - lower.altitude) * (clamped - lower.mark)) / (upper.mark - lower.mark);
}

export const BADGES = [
    { id: 'first', icon: '🥾', name: 'Langkah Pertama', hint: 'Simpan satu responden' },
    { id: 'flawless', icon: '🎯', name: 'Tanpa Koreksi', hint: 'Satu responden tanpa Backspace atau salah tekan' },
    { id: 'fast', icon: '⚡', name: 'Kilat', hint: 'Satu responden di bawah 60 detik' },
    { id: 'five', icon: '🔥', name: 'Lima Sehari', hint: '5 responden dalam sehari' },
    { id: 'ten', icon: '💪', name: 'Sepuluh Sehari', hint: '10 responden dalam sehari' },
    { id: 'twenty', icon: '🚀', name: 'Dua Puluh Sehari', hint: '20 responden dalam sehari' },
    { id: 'summit', icon: '🌄', name: 'Puncak Mahameru', hint: 'Semua responden terinput' },
];
