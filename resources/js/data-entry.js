import { chime, confetti, formatDuration, formatEta, median, melodyNote, randomPraise, thud } from './cheer';
import { altitudeAt, BADGES, CAMPS, pointAt, trailPath } from './journey';

const CAMP_CHEERS = {
    25: 'Sampai di Ranu Kumbolo! ⛺',
    50: 'Sampai di Kalimati! 🏕️',
    75: 'Sampai di Arcopodo! Puncak sudah terlihat. 🏔️',
};

// Durasi di atas ini dianggap terpotong istirahat, jadi tidak dihitung ke rata-rata dan rekor.
const MAX_TIMED_SECONDS = 600;

const todayKey = () => new Date().toLocaleDateString('sv');

const normalize = (value) =>
    (value ?? '')
        .toString()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .trim();

// Huruf query muncul berurutan di dalam teks, walau tidak berdampingan ("bdi" cocok dengan "budi").
const isSubsequence = (query, text) => {
    let i = 0;

    for (const char of text) {
        if (char === query[i]) i++;
        if (i === query.length) return true;
    }

    return false;
};

// Makin kecil makin relevan; null berarti tidak cocok.
const score = (query, respondent) => {
    const name = respondent._name;
    const code = respondent._code;

    if (code && code === query) return 0;
    if (name.startsWith(query)) return 1;
    if (code && code.startsWith(query)) return 2;
    if (name.split(/\s+/).some((word) => word.startsWith(query))) return 3;
    if (name.includes(query)) return 4;
    if (respondent._info.includes(query)) return 5;
    if (query.length >= 3 && isSubsequence(query, name)) return 6;

    return null;
};

// Batas baris yang digambar di daftar nama; sisanya ditemukan lewat pencarian.
const MAX_OPTIONS = 200;

export default (config) => ({
    questions: config.questions,
    respondents: config.respondents.map((r) => ({ ...r, _name: normalize(r.name), _code: normalize(r.code), _info: normalize(r.info) })),
    suggestions: config.suggestions ?? {},

    phase: 'name',
    query: '',
    highlight: 0,
    browsing: false,
    open: false,
    respondent: null,
    answers: [],
    current: 0,
    buffer: '',
    otherOpen: false,
    otherText: '',
    otherHighlight: -1,
    rejected: false,
    cancelArmed: false,
    saving: false,
    error: '',
    lastSaved: null,

    // Input bersama: siapa sedang mengisi responden mana, diperbarui berkala dari server.
    locks: {},
    lockWarning: null,
    expectNew: false,

    // Penyemangat: statistik kecepatan disimpan di browser ini saja, tidak di database.
    stats: { recent: [], best: null, day: '', today: 0, badges: [] },
    combo: 0,
    flawless: true,
    finale: false,
    trailPath,
    camps: CAMPS.map((camp) => ({ ...camp, ...pointAt(camp.mark) })),
    startedAt: null,
    now: Date.now(),
    cheer: null,
    cheerPulse: false,
    muted: false,

    init() {
        this.loadStats();
        setInterval(() => (this.now = Date.now()), 1000);
        // Survei yang dibagikan disegarkan lebih sering, supaya progres tim terasa langsung.
        setInterval(() => this.poll(), config.shared ? 6000 : 30000);
        this.restoreDraft();

        if (this.phase === 'name') {
            this.focusName();
        }
    },

    // Daftar dibuka langsung, tidak menunggu event focus: event itu tidak muncul
    // kalau jendela browser sedang tidak aktif saat halaman selesai dimuat.
    focusName() {
        this.open = true;
        this.$nextTick(() => this.$refs.name?.focus());
    },

    get doneCount() {
        return this.respondents.filter((r) => r.done).length;
    },

    get matches() {
        const query = normalize(this.query);

        // Kolom kosong menampilkan seluruh daftar seperti select biasa, yang belum diinput di atas.
        if (query === '') {
            return [...this.respondents]
                .sort((a, b) => a.done - b.done || a._name.localeCompare(b._name))
                .slice(0, MAX_OPTIONS);
        }

        return this.respondents
            .map((r) => ({ r, s: score(query, r) }))
            .filter((item) => item.s !== null)
            .sort((a, b) => a.s - b.s || a.r.done - b.r.done || a.r._name.localeCompare(b.r._name))
            .slice(0, MAX_OPTIONS)
            .map((item) => item.r);
    },

    get question() {
        return this.questions[this.current];
    },

    get percent() {
        return this.respondents.length === 0 ? 0 : (this.doneCount / this.respondents.length) * 100;
    },

    get remaining() {
        return this.respondents.length - this.doneCount;
    },

    // ---- Pendakian: posisi di jalur mengikuti persentase responden yang sudah terinput ----

    get climber() {
        return pointAt(this.percent);
    },

    get altitudeLabel() {
        return `${Math.round(altitudeAt(this.percent)).toLocaleString('id-ID')} mdpl`;
    },

    get nextCampLabel() {
        const total = this.respondents.length;
        const camp = this.camps.find((item) => item.mark > 0 && Math.ceil((total * item.mark) / 100) > this.doneCount);

        return camp ? `${Math.ceil((total * camp.mark) / 100) - this.doneCount} responden lagi ke ${camp.name}` : null;
    },

    // Langit: malam di awal, fajar mulai 40%, terang menjelang puncak.
    get dawn() {
        return Math.max(0, Math.min(1, (this.percent - 40) / 40));
    },

    get daylight() {
        return Math.max(0, Math.min(1, (this.percent - 80) / 20));
    },

    get badges() {
        return BADGES.map((badge) => ({ ...badge, earned: this.stats.badges.includes(badge.id) }));
    },

    get answeredCount() {
        return this.questions.filter((question, i) => this.isAnswered(i)).length;
    },

    get todayCount() {
        return this.stats.day === todayKey() ? this.stats.today : 0;
    },

    // Kecepatan dari sesi di browser ini kalau sudah cukup contoh, kalau belum dari riwayat server.
    get paceSeconds() {
        return this.stats.recent.length >= 3 ? median(this.stats.recent) : (config.pace ?? median(this.stats.recent));
    },

    get paceLabel() {
        return this.paceSeconds ? formatDuration(this.paceSeconds) : null;
    },

    get bestLabel() {
        return this.stats.best === null ? null : formatDuration(this.stats.best);
    },

    get etaLabel() {
        return this.remaining > 0 && this.paceSeconds ? formatEta(this.remaining * this.paceSeconds) : null;
    },

    get elapsedLabel() {
        if (!this.startedAt) return null;

        const seconds = Math.max(0, Math.floor((this.now - this.startedAt) / 1000));

        return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
    },

    get otherMatches() {
        const typed = normalize(this.otherText);
        const known = this.suggestions[this.question?.id] ?? [];

        return known.filter((text) => normalize(text).includes(typed) && normalize(text) !== typed).slice(0, 5);
    },

    // ---- Tahap 1: memilih nama ----

    onNameKey(event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;

            // Panah pertama pada daftar yang tertutup hanya membukanya.
            if (this.open) {
                this.highlight = Math.max(0, Math.min(this.highlight + step, this.matches.length - 1));
            }

            this.open = true;
            this.browsing = true;
            this.$nextTick(() => {
                document.getElementById(`respondent-option-${this.highlight}`)?.scrollIntoView({ block: 'nearest' });
            });
        } else if (event.key === 'Escape') {
            this.open = false;
            this.lockWarning = null;
        } else if (event.key === 'Enter') {
            // Tanpa ini Enter yang sama ikut terbaca sebagai jawaban soal pertama.
            event.preventDefault();
            event.stopPropagation();
            const picked = this.matches[this.highlight];

            // Enter pada kolom kosong diabaikan, supaya Enter yang kebablasan setelah soal
            // terakhir tidak langsung membuka responden berikutnya di daftar.
            if (this.query.trim() === '' && !this.browsing) return;

            if (picked) {
                this.pick(picked);
            } else if (this.query.trim() !== '') {
                this.addRespondent();
            }
        } else if (event.key === 'z' && (event.ctrlKey || event.metaKey) && this.query === '' && this.lastSaved) {
            event.preventDefault();
            this.pick(this.lastSaved, this.questions.length - 1);
        }
    },

    // Ambil keadaan terbaru: yang sudah terinput, yang sedang diisi orang lain, dan responden baru.
    async poll() {
        if (document.hidden || this.saving) return;

        try {
            const maxId = this.respondents.reduce((max, r) => Math.max(max, r.id), 0);
            const status = await this.$wire.status(maxId, this.phase === 'answers' ? this.respondent?.id ?? null : null);
            const done = new Set(status.done);

            for (const respondent of status.respondents) {
                if (!this.respondents.some((r) => r.id === respondent.id)) {
                    this.respondents.push({ ...respondent, _name: normalize(respondent.name), _code: normalize(respondent.code), _info: normalize(respondent.info) });
                }
            }

            for (const respondent of this.respondents) {
                respondent.done = done.has(respondent.id);
            }

            this.locks = status.locks ?? {};
        } catch (e) {
            // Koneksi sempat putus; coba lagi pada putaran berikutnya.
        }
    },

    async pick(respondent, startAt = 0) {
        if (this.questions.length === 0 || this.saving) return;

        // Sedang diisi orang lain: minta Enter sekali lagi sebelum benar-benar dibuka.
        if (this.locks[respondent.id] && this.lockWarning !== respondent.id) {
            this.lockWarning = respondent.id;

            return;
        }

        this.lockWarning = null;
        this.error = '';
        let answers = this.questions.map(() => null);

        if (respondent.done) {
            try {
                const saved = await this.$wire.load(respondent.id);
                answers = this.questions.map((question) => {
                    const row = saved.find((item) => item.q === question.id);
                    const indexOf = (id) => question.options.findIndex((option) => option.id === id);

                    if (!row) return null;
                    if (row.type === 'blank') return { type: 'blank' };
                    if (row.type === 'value') return question.type === 'choice' ? null : { type: 'value', text: row.text };

                    if (row.type === 'multi') {
                        return {
                            type: 'multi',
                            indexes: row.options.map(indexOf).filter((index) => index !== -1),
                            other: row.other ? (row.text ?? '') : null,
                        };
                    }

                    if (row.type === 'other') return { type: 'other', text: row.text ?? '' };

                    return indexOf(row.option) === -1 ? null : { type: 'option', index: indexOf(row.option) };
                });
            } catch (e) {
                this.error = 'Gagal memuat jawaban tersimpan. Coba lagi.';

                return;
            }
        }

        this.respondent = respondent;
        this.answers = answers;
        this.phase = 'answers';
        this.buffer = '';
        this.cancelArmed = false;
        this.open = false;
        this.startedAt = respondent.done ? null : Date.now();
        this.now = Date.now();
        // Dicatat saat dibuka: kalau ternyata sudah ada yang menyimpan lebih dulu, server menolak menimpanya.
        this.expectNew = !respondent.done;
        this.$wire.claim(respondent.id).catch(() => {});
        this.combo = 0;
        this.flawless = true;
        this.$refs.name?.blur();
        this.goTo(startAt);
    },

    async addRespondent() {
        try {
            const created = await this.$wire.addRespondent(this.query.trim());
            const respondent = { ...created, _name: normalize(created.name), _code: normalize(created.code), _info: normalize(created.info) };

            this.respondents.push(respondent);
            this.pick(respondent);
        } catch (e) {
            this.error = 'Gagal menambah responden baru.';
        }
    },

    // ---- Tahap 2: menjawab dengan keyboard ----

    onKey(event) {
        if (this.finale) {
            if (event.key === 'Escape') this.closeFinale();

            return;
        }

        if (this.phase !== 'answers' || this.otherOpen || this.saving) return;
        if (event.ctrlKey || event.metaKey || event.altKey) return;

        // Fokus sempat lepas dari kolom soal isian (mis. setelah klik di tempat lain): kembalikan.
        if (this.question.type !== 'choice') {
            this.focusValueField();

            return;
        }

        const key = event.key;

        if (key !== 'Escape') this.cancelArmed = false;

        if (/^[0-9]$/.test(key)) {
            event.preventDefault();
            this.onDigit(key);
        } else if (key === '+' || key === '=' || key === 'l' || key === 'L') {
            event.preventDefault();
            this.question.hasOther ? this.toggleOther() : this.reject();
        } else if (key === 'Backspace') {
            event.preventDefault();
            this.buffer !== '' ? (this.buffer = '') : this.current > 0 ? this.stepBack() : this.reject();
        } else if (key === 'ArrowUp') {
            event.preventDefault();
            if (this.current > 0) this.stepBack();
        } else if (key === 'ArrowDown') {
            event.preventDefault();
            if (this.current < this.questions.length - 1) this.goTo(this.current + 1);
        } else if (key === 'Enter') {
            event.preventDefault();

            if (this.buffer !== '') {
                this.choose(parseInt(this.buffer, 10));
            } else if (this.isAnswered(this.current)) {
                this.advance();
            } else {
                this.reject();
            }
        } else if (key === 'Escape') {
            event.preventDefault();
            this.cancelArmed ? this.reset() : (this.cancelArmed = true);
        }
    },

    // Soal dengan 10 opsi atau lebih butuh dua digit: angka pertama ditahan dulu
    // hanya kalau masih mungkin disambung (mis. "1" pada soal 12 opsi), selebihnya langsung dipilih.
    onDigit(digit) {
        const count = this.question.options.length;

        if (this.buffer === '' && digit === '0') {
            this.setAnswer({ type: 'blank' });

            return;
        }

        const value = parseInt(this.buffer + digit, 10);

        if (value < 1 || value > count) {
            this.buffer = '';
            this.reject();
        } else if (value * 10 > count) {
            this.choose(value);
        } else {
            this.buffer = String(value);
        }
    },

    // Soal biasa: pilih lalu langsung pindah. Soal multi-jawaban: angka menyalakan/mematikan
    // opsi dan tetap di soal yang sama sampai Enter ditekan.
    choose(number) {
        if (!this.question.multiple) {
            this.setAnswer({ type: 'option', index: number - 1 });

            return;
        }

        const answer = this.multiAnswer();
        const index = number - 1;

        answer.indexes = answer.indexes.includes(index)
            ? answer.indexes.filter((item) => item !== index)
            : [...answer.indexes, index].sort((a, b) => a - b);

        this.setMulti(answer);
    },

    multiAnswer() {
        const existing = this.answers[this.current];

        return existing?.type === 'multi'
            ? { type: 'multi', indexes: [...existing.indexes], other: existing.other }
            : { type: 'multi', indexes: [], other: null };
    },

    setMulti(answer) {
        this.buffer = '';
        this.answers[this.current] = answer.indexes.length === 0 && answer.other === null ? null : answer;
        this.note();
        this.saveDraft();
    },

    // Pada soal multi-jawaban, "+" kedua kalinya mencabut Lainnya yang sudah dicentang.
    toggleOther() {
        const existing = this.answers[this.current];

        if (this.question.multiple && existing?.type === 'multi' && existing.other !== null) {
            this.setMulti({ ...this.multiAnswer(), other: null });
        } else {
            this.openOther();
        }
    },

    isAnswered(index) {
        const answer = this.answers[index];

        return !!answer && (answer.type !== 'multi' || answer.indexes.length > 0 || answer.other !== null);
    },

    isSelected(questionIndex, optionIndex) {
        const answer = this.answers[questionIndex];

        return answer?.type === 'multi'
            ? answer.indexes.includes(optionIndex)
            : answer?.type === 'option' && answer.index === optionIndex;
    },

    otherLabel(questionIndex) {
        const answer = this.answers[questionIndex];
        const text = answer?.type === 'multi' ? answer.other : answer?.type === 'other' ? answer.text : null;

        return text === null ? null : text === '' ? 'Lainnya' : `Lainnya: ${text}`;
    },

    // Padanan klik/sentuh untuk layar tanpa keyboard.
    clickOption(questionIndex, number) {
        if (this.otherOpen || this.saving) return;

        this.current = questionIndex;
        this.choose(number);
    },

    clickOther(questionIndex) {
        if (this.saving) return;

        this.current = questionIndex;
        this.toggleOther();
    },

    setAnswer(answer) {
        this.buffer = '';
        this.answers[this.current] = answer;
        this.combo++;
        this.note();
        this.advance();
    },

    // Mundur berarti ada yang dikoreksi: rentetan putus dan responden ini bukan lagi "tanpa koreksi".
    stepBack() {
        this.combo = 0;
        this.flawless = false;
        this.goTo(this.current - 1);
    },

    note() {
        if (!this.muted) melodyNote();
    },

    openOther() {
        const existing = this.answers[this.current];

        this.buffer = '';
        this.otherText = existing?.type === 'other' ? existing.text : '';
        this.otherHighlight = -1;
        this.otherOpen = true;
        this.$nextTick(() => document.getElementById(`other-${this.current}`)?.focus());
    },

    onOtherKey(event) {
        event.stopPropagation();

        if (!this.otherOpen || this.saving) return;

        if (event.key === 'Enter') {
            event.preventDefault();
            const text = this.otherHighlight >= 0 ? this.otherMatches[this.otherHighlight] : this.otherText;

            this.closeOther(event.target);

            if (this.question.multiple) {
                this.setMulti({ ...this.multiAnswer(), other: (text ?? '').trim() });
            } else {
                this.setAnswer({ type: 'other', text: (text ?? '').trim() });
            }
        } else if (event.key === 'Escape') {
            event.preventDefault();
            this.closeOther(event.target);
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;

            this.otherHighlight = Math.max(-1, Math.min(this.otherHighlight + step, this.otherMatches.length - 1));
        } else if (event.key === 'Tab' && this.otherMatches.length > 0) {
            event.preventDefault();
            this.otherText = this.otherMatches[Math.max(this.otherHighlight, 0)];
            this.otherHighlight = -1;
        } else {
            this.otherHighlight = -1;
        }
    },

    // Fokus dilepas saat itu juga: browser baru melepasnya dari elemen tersembunyi pada frame
    // berikutnya, dan ketukan angka yang datang lebih cepat dari itu akan tertelan kolom teks.
    closeOther(input) {
        this.otherOpen = false;
        input.blur();
    },

    advance() {
        if (this.current < this.questions.length - 1) {
            this.goTo(this.current + 1);

            return;
        }

        const missing = this.questions.findIndex((question, i) => !this.isAnswered(i));

        missing === -1 ? this.save() : this.goTo(missing);
    },

    goTo(index) {
        this.current = index;
        this.buffer = '';
        this.saveDraft();

        if (document.activeElement?.id?.startsWith('value-')) document.activeElement.blur();

        this.$nextTick(() => {
            this.focusValueField();
            document.getElementById(`question-${index}`)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        });
    },

    // ---- Soal isian angka/teks: diketik di kolomnya, Enter untuk lanjut ----

    onValueKey(event, index) {
        event.stopPropagation();

        if (this.saving || this.finale) return;

        const field = event.target;
        const key = event.key;

        if (key === 'Enter') {
            event.preventDefault();
            const text = field.value.trim();

            if (text === '') {
                this.setAnswer({ type: 'blank' });
            } else if (this.questions[index].type === 'number' && !/^-?\d+([.,]\d+)?$/.test(text)) {
                this.reject();
            } else {
                this.setAnswer({ type: 'value', text });
            }
        } else if (key === 'Escape') {
            event.preventDefault();
            this.cancelArmed ? this.reset() : (this.cancelArmed = true);
        } else if (key === 'ArrowUp' || (key === 'Backspace' && field.value === '')) {
            event.preventDefault();
            this.current > 0 ? this.stepBack() : this.reject();
        } else if (key === 'ArrowDown') {
            event.preventDefault();
            if (this.current < this.questions.length - 1) this.goTo(this.current + 1);
        } else {
            this.cancelArmed = false;
        }
    },

    // Soal isian punya kolom ketik sendiri; fokus dipindah ke sana begitu soalnya aktif.
    focusValueField() {
        const field = document.getElementById(`value-${this.current}`);

        if (field && this.phase === 'answers' && document.activeElement !== field) {
            field.focus();
            field.select();
        }

        return !!field;
    },

    focusValue(index) {
        if (this.phase === 'answers' && this.current !== index && !this.saving) this.goTo(index);
    },

    reject() {
        this.combo = 0;
        this.flawless = false;

        if (!this.muted) thud();

        this.rejected = false;
        this.$nextTick(() => {
            this.rejected = true;
            setTimeout(() => (this.rejected = false), 350);
        });
    },

    async save() {
        if (this.saving) return;

        this.saving = true;
        this.error = '';

        const answers = [...this.answers];
        const payload = this.questions.map((question, i) => {
            const answer = answers[i];

            if (answer.type === 'value') {
                return { q: question.id, type: 'value', text: answer.text };
            }

            if (answer.type === 'multi') {
                return {
                    q: question.id,
                    type: 'multi',
                    options: answer.indexes.map((index) => question.options[index].id),
                    other: answer.other !== null,
                    text: answer.other,
                };
            }

            return {
                q: question.id,
                type: answer.type,
                option: answer.type === 'option' ? question.options[answer.index].id : null,
                text: answer.type === 'other' ? answer.text : null,
            };
        });

        let result;

        try {
            result = await this.$wire.save(this.respondent.id, payload, this.expectNew);
        } catch (e) {
            this.saving = false;
            this.error = 'Gagal menyimpan. Periksa koneksi, lalu tekan Enter untuk mencoba lagi.';

            return;
        }

        if (result?.conflict) {
            this.saving = false;
            this.expectNew = false;
            this.error = `Responden ini sudah diinput oleh ${result.conflict.by} pukul ${result.conflict.at}. Tekan Enter untuk menimpanya dengan jawaban Anda, atau Esc dua kali untuk batal.`;

            return;
        }

        this.questions.forEach((question, i) => {
            const answer = answers[i];
            const text = answer.type === 'multi' ? answer.other : answer.type === 'other' ? answer.text : null;

            if (text) {
                const known = (this.suggestions[question.id] ??= []);

                if (!known.includes(text)) known.push(text);
            }
        });

        const respondent = this.respondent;
        const wasNew = !respondent.done;
        const before = this.doneCount;
        const seconds = this.startedAt ? (Date.now() - this.startedAt) / 1000 : null;

        respondent.done = true;
        this.lastSaved = respondent;
        this.saving = false;
        this.reset(false);
        this.celebrate(respondent, wasNew, before, seconds);
    },

    // ---- Penyemangat ----

    celebrate(respondent, wasNew, before, seconds) {
        if (!wasNew) {
            this.showCheer('Perubahan tersimpan.', respondent.name);

            return;
        }

        const total = this.respondents.length;
        const done = this.doneCount;
        const timed = seconds !== null && seconds <= MAX_TIMED_SECONDS;
        const isRecord = timed && this.stats.recent.length >= 3 && seconds < this.stats.best;

        if (this.stats.day !== todayKey()) {
            this.stats.day = todayKey();
            this.stats.today = 0;
        }

        this.stats.today++;

        if (timed) {
            this.stats.recent = [...this.stats.recent, seconds].slice(-15);
            this.stats.best = this.stats.best === null ? seconds : Math.min(this.stats.best, seconds);
        }

        const earned = this.awardBadges({
            first: true,
            flawless: this.flawless,
            fast: timed && seconds < 60,
            five: this.stats.today >= 5,
            ten: this.stats.today >= 10,
            twenty: this.stats.today >= 20,
            summit: done === total,
        });

        this.storeStats();

        const crossed = [75, 50, 25].find((mark) => (before / total) * 100 < mark && (done / total) * 100 >= mark);
        const badgeNote = earned.length ? ` · lencana baru: ${earned.map((badge) => `${badge.icon} ${badge.name}`).join(', ')}` : '';
        const detail = `${respondent.name} tersimpan${timed ? ` · ${formatDuration(seconds)}` : ''}${badgeNote}`;
        let title = randomPraise();
        let effect = earned.length ? 'big' : 'small';
        let sound = earned.length ? 'record' : 'save';

        if (done === total) {
            title = 'Puncak Mahameru! Semua responden terinput. 🌄';
            effect = 'finale';
            sound = 'finale';
            this.finale = true;
            setTimeout(() => confetti('finale'), 1800);
        } else if (crossed) {
            title = CAMP_CHEERS[crossed];
            effect = 'big';
            sound = 'milestone';
        } else if (total - done <= 5) {
            title = `Tinggal ${total - done} lagi! 💪`;
        } else if (isRecord) {
            title = `Rekor baru: ${formatDuration(seconds)} ⚡`;
            sound = 'record';
        } else if (this.stats.today % 5 === 0) {
            title = `Sudah ${this.stats.today} responden hari ini. 🔥`;
        }

        this.showCheer(title, detail);
        confetti(effect);

        if (!this.muted) chime(sound);
    },

    awardBadges(conditions) {
        const earned = BADGES.filter((badge) => conditions[badge.id] && !this.stats.badges.includes(badge.id));

        this.stats.badges = [...this.stats.badges, ...earned.map((badge) => badge.id)];

        return earned;
    },

    closeFinale() {
        this.finale = false;
        this.focusName();
    },

    showCheer(title, detail) {
        this.cheer = { title, detail };
        this.cheerPulse = false;
        this.$nextTick(() => (this.cheerPulse = true));
    },

    toggleSound() {
        this.muted = !this.muted;

        try {
            localStorage.setItem('semangat-bunyi', this.muted ? 'off' : 'on');
        } catch (e) {
            // Abaikan.
        }

        if (!this.muted) chime('save');

        this.$refs.name?.focus();
    },

    get statsKey() {
        return `semangat-survei-${config.surveyId}`;
    },

    loadStats() {
        try {
            const stored = JSON.parse(localStorage.getItem(this.statsKey) ?? 'null');

            if (stored && Array.isArray(stored.recent)) {
                this.stats = {
                    recent: stored.recent,
                    best: stored.best ?? null,
                    day: stored.day ?? '',
                    today: stored.today ?? 0,
                    badges: Array.isArray(stored.badges) ? stored.badges : [],
                };
            }

            this.muted = localStorage.getItem('semangat-bunyi') === 'off';
        } catch (e) {
            // Tanpa penyimpanan lokal, statistik hanya berlaku selama halaman terbuka.
        }
    },

    storeStats() {
        try {
            localStorage.setItem(this.statsKey, JSON.stringify(this.stats));
        } catch (e) {
            // Abaikan.
        }
    },

    reset(release = true) {
        // Batal mengisi: lepaskan tanda "sedang diisi". Sesudah menyimpan, server yang melepasnya.
        if (release && this.respondent) this.$wire.release(this.respondent.id).catch(() => {});

        this.phase = 'name';
        this.error = '';
        this.lockWarning = null;
        this.respondent = null;
        this.answers = [];
        this.current = 0;
        this.buffer = '';
        this.query = '';
        this.highlight = 0;
        this.browsing = false;
        this.otherOpen = false;
        this.cancelArmed = false;
        this.startedAt = null;
        this.clearDraft();
        window.scrollTo({ top: 0 });
        this.focusName();
    },

    answerLabel(index) {
        const answer = this.answers[index];

        if (!answer) return '';
        if (answer.type === 'blank') return 'Kosong';
        if (answer.type === 'value') return answer.text;
        if (answer.type === 'other') return this.otherLabel(index);

        if (answer.type === 'multi') {
            const labels = answer.indexes.map((item) => this.questions[index].options[item].label);

            return [...labels, ...(answer.other === null ? [] : [this.otherLabel(index)])].join(', ');
        }

        return this.questions[index].options[answer.index].label;
    },

    // ---- Draft lokal: jawaban yang sedang diketik tidak hilang kalau tab tertutup ----

    get draftKey() {
        return `draft-survei-${config.surveyId}`;
    },

    saveDraft() {
        if (this.phase !== 'answers') return;

        try {
            localStorage.setItem(
                this.draftKey,
                JSON.stringify({ respondentId: this.respondent.id, answers: this.answers, current: this.current }),
            );
        } catch (e) {
            // Penyimpanan lokal tidak tersedia; input tetap jalan tanpa draft.
        }
    },

    clearDraft() {
        try {
            localStorage.removeItem(this.draftKey);
        } catch (e) {
            // Abaikan.
        }
    },

    // Soal bisa berubah sejak draft disimpan; jawaban yang tidak lagi cocok dikosongkan.
    validDraftAnswer(answer, question) {
        if (!answer || answer.type === 'blank') return answer;
        if (answer.type === 'value' || question.type !== 'choice') return answer.type === 'value' && question.type !== 'choice' ? answer : null;

        if (answer.type === 'multi') {
            const fits = question.multiple && answer.indexes.every((index) => question.options[index]);

            return fits && (answer.other === null || question.hasOther) ? answer : null;
        }

        if (question.multiple) return null;
        if (answer.type === 'other') return question.hasOther ? answer : null;

        return question.options[answer.index] ? answer : null;
    },

    restoreDraft() {
        try {
            const draft = JSON.parse(localStorage.getItem(this.draftKey) ?? 'null');
            const respondent = draft && this.respondents.find((r) => r.id === draft.respondentId);

            if (!respondent || draft.answers.length !== this.questions.length) return;

            this.respondent = respondent;
            this.answers = draft.answers.map((answer, i) => this.validDraftAnswer(answer, this.questions[i]));
            this.phase = 'answers';
            this.goTo(Math.min(draft.current, this.questions.length - 1));
        } catch (e) {
            // Draft rusak; mulai dari awal.
        }
    },
});
