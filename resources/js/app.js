import './bootstrap';
import Alpine from 'alpinejs';
import './spa-navigation';

const MONTHS_ID = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

/**
 * Pemilih bulan (periode) yang tampil seperti kalender.
 * Dipakai karena <input type="month"> tidak didukung Firefox dan jatuh menjadi teks.
 */
window.monthPicker = (initial, allowEmpty = false) => {
    const now = new Date();
    const parts = String(initial || '').split('-');
    let year = parseInt(parts[0], 10);
    let month = parseInt(parts[1], 10);
    const hasValidInitial = /^\d{4}-(0[1-9]|1[0-2])$/.test(String(initial || ''));

    if (!Number.isInteger(year) || year < 1900) {
        year = now.getFullYear();
    }
    if (!Number.isInteger(month) || month < 1 || month > 12) {
        month = now.getMonth() + 1;
    }

    return {
        months: MONTHS_ID,
        year,
        month,
        open: false,
        allowEmpty: Boolean(allowEmpty),
        hasValue: hasValidInitial || ! Boolean(allowEmpty),
        todayYear: now.getFullYear(),
        todayMonth: now.getMonth() + 1,

        get value() {
            if (! this.hasValue) {
                return '';
            }

            return `${String(this.year).padStart(4, '0')}-${String(this.month).padStart(2, '0')}`;
        },

        get label() {
            if (! this.hasValue) {
                return 'Semua periode';
            }

            return `${this.months[this.month - 1]} ${this.year}`;
        },

        isSelected(m) {
            return this.hasValue && m === this.month;
        },

        cellClass(m) {
            return {
                'is-selected': this.hasValue && m === this.month,
                'is-current': this.year === this.todayYear && m === this.todayMonth,
            };
        },

        toggle() {
            this.open = !this.open;
            if (this.open) {
                this.$nextTick(() => {
                    this.$refs.panel?.querySelector('.is-selected')?.focus();
                });
            }
        },

        close() {
            if (!this.open) {
                return;
            }
            const panel = this.$refs.panel;
            const focusWasInside = panel ? panel.contains(document.activeElement) : false;
            this.open = false;
            if (focusWasInside) {
                this.$refs.trigger?.focus();
            }
        },

        select(m) {
            this.month = m;
            this.hasValue = true;
            this.commit();
            this.close();
            this.$refs.trigger?.focus();
        },

        pickThisMonth() {
            this.year = this.todayYear;
            this.month = this.todayMonth;
            this.hasValue = true;
            this.commit();
            this.close();
            this.$refs.trigger?.focus();
        },

        clear() {
            this.hasValue = false;
            this.commit();
            this.close();
            this.$refs.trigger?.focus();
        },

        prevYear() {
            this.year -= 1;
        },

        nextYear() {
            this.year += 1;
        },

        move(step) {
            const total = (this.year * 12) + (this.month - 1) + step;
            this.year = Math.floor(total / 12);
            this.month = ((total % 12) + 12) % 12 + 1;
        },

        commit() {
            const input = this.$refs.hidden;
            if (!input) {
                return;
            }
            input.value = this.value;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
    };
};

window.Alpine = Alpine;

Alpine.start();