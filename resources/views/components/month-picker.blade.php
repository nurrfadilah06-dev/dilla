@props([
    'id' => 'month-picker',
    'name' => 'period',
    'value' => '',
    'label' => 'Pilih periode',
    'allowEmpty' => false,
])

@php
    $raw = (string) old($name, $value);
    $isValid = (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw);
    $initial = $isValid ? $raw : ($allowEmpty ? '' : now()->format('Y-m'));
@endphp

<div class="month-picker"
     x-data="monthPicker(@js($initial), @js((bool) $allowEmpty))"
     @click.outside="close()"
     @keydown.escape.stop="close()">
    <input type="hidden" name="{{ $name }}" x-ref="hidden" value="{{ $initial }}">

    <button type="button" id="{{ $id }}" x-ref="trigger"
            class="month-picker-trigger"
            @click="toggle()"
            :aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="dialog"
            aria-controls="{{ $id }}-panel">
        <span x-text="label"></span>
        <span class="month-picker-icon" aria-hidden="true">▦</span>
    </button>

    <div id="{{ $id }}-panel" class="month-picker-panel" x-show="open" x-cloak x-ref="panel"
         role="dialog" aria-label="{{ $label }}"
         @keydown.arrow-left.prevent="move(-1)"
         @keydown.arrow-right.prevent="move(1)"
         @keydown.arrow-up.prevent="move(-3)"
         @keydown.arrow-down.prevent="move(3)">
        <div class="month-picker-head">
            <button type="button" class="month-picker-nav" @click="prevYear()" aria-label="Tahun sebelumnya">‹</button>
            <strong x-text="year"></strong>
            <button type="button" class="month-picker-nav" @click="nextYear()" aria-label="Tahun berikutnya">›</button>
        </div>

        <div class="month-picker-grid" role="grid">
            <template x-for="(m, idx) in months" :key="idx">
                <button type="button" role="gridcell"
                        class="month-picker-cell"
                        :class="cellClass(idx + 1)"
                        :aria-selected="isSelected(idx + 1) ? 'true' : 'false'"
                        :aria-label="m + ' ' + year"
                        @click="select(idx + 1)"
                        x-text="m.slice(0, 3)"></button>
            </template>
        </div>

        <div class="month-picker-foot">
            <template x-if="allowEmpty">
                <button type="button" class="month-picker-link" @click="clear()">Semua periode</button>
            </template>
            <template x-if="! allowEmpty">
                <button type="button" class="month-picker-link" @click="pickThisMonth()">Bulan ini</button>
            </template>
            <button type="button" class="month-picker-link" @click="close()">Tutup</button>
        </div>
    </div>
</div>