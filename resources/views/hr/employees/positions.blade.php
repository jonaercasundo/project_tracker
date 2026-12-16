@php
    $selectedPositions = collect(old('positions', $employee->positions()))->filter(fn ($role) => is_string($role) && filled($role))->values();
@endphp
<div class="relative min-w-0" x-data="{
    titles: @js($suggestions['position']),
    itTitles: @js($itPositions),
    selected: @js($selectedPositions),
    open: false, search: '',
    get isIT() { return this.department.trim().toUpperCase() === 'IT' },
    get choices() {
        const defaults = this.isIT ? this.itTitles : this.titles
        const choices = [...defaults]
        for (const title of this.selected) {
            const index = choices.findIndex(item => item.toLowerCase() === title.toLowerCase())
            if (index === -1) choices.push(title)
            else choices[index] = title
        }
        return choices.filter(item => this.isIT || item.toLowerCase().includes(this.search.trim().toLowerCase()))
    },
    add() {
        const title = this.search.trim()
        if (!title) return
        const match = this.choices.find(item => item.toLowerCase() === title.toLowerCase()) ?? title
        if (!this.selected.includes(match)) this.selected.push(match)
        this.search = ''
    },
    close() { this.open = false; this.search = '' }
}" x-init="$watch('department', () => close())"
    @click.outside="close()" @keydown.escape.stop="close(); $refs.trigger.focus()"
    @focusout="if (!$el.contains($event.relatedTarget)) close()">
    <input type="hidden" name="positions_present" value="1" disabled x-bind:disabled="false">
    <template x-for="title in selected" :key="title">
        <input type="hidden" name="positions[]" :value="title">
    </template>
    <div class="flex items-center justify-between gap-2">
        <span id="positions-label">Positions</span>
        <span x-cloak x-show="selected.length" aria-live="polite" class="text-xs font-semibold text-blue-700" x-text="selected.length + ' selected'"></span>
    </div>
    <button type="button" x-ref="trigger" x-show="!isIT" aria-controls="employee-positions" :aria-expanded="open.toString()"
            @click="if (open) close(); else { open = true; $nextTick(() => $refs.search.focus()) }"
            class="mt-1 flex w-full items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-left text-sm font-normal focus:border-blue-500 focus:ring-2">
        <span class="min-w-0 break-words" :class="selected.length ? 'text-slate-900' : 'text-slate-400'" x-text="selected.join(', ') || 'Select positions'"></span>
        <svg aria-hidden="true" class="h-4 w-4 shrink-0 text-slate-500" :class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
    </button>
    <div id="employee-positions" role="group" aria-labelledby="positions-label" x-cloak x-show="isIT || open"
         class="mt-1 w-full rounded-xl border border-slate-200 bg-white p-1"
         :class="isIT ? '' : 'absolute left-0 top-full z-40 shadow-lg'">
        <div x-show="!isIT" class="p-1">
            <input type="search" x-ref="search" x-model="search" maxlength="100" autocomplete="off"
                   aria-label="Search or add position" placeholder="Search or add position" @keydown.enter.prevent="add()"
                   class="block w-full rounded-lg border-slate-200 text-sm font-normal">
        </div>
        <div :class="isIT ? 'space-y-1' : 'max-h-48 overflow-y-auto'">
            <template x-for="title in choices" :key="title">
                <label class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm hover:bg-slate-50"
                       :class="selected.includes(title) ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-slate-700 font-normal'">
                    <input type="checkbox" :value="title" x-model="selected" class="h-4 w-4 shrink-0 rounded border-slate-300 text-blue-700 focus:ring-blue-500">
                    <span class="min-w-0 break-words" x-text="title"></span>
                </label>
            </template>
        </div>
        <button type="button" x-show="!isIT && search.trim() && !choices.some(item => item.toLowerCase() === search.trim().toLowerCase())"
                @click="add()" class="w-full break-words px-3 py-2 text-left text-sm text-blue-700" x-text="'+ Add ' + search.trim()"></button>
        <div x-show="!isIT" class="flex items-center justify-between border-t border-slate-100 p-2">
            <button type="button" @click="selected = []" class="text-xs font-semibold text-slate-500">Clear</button>
            <button type="button" @click="close(); $refs.trigger.focus()" class="rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white">Done</button>
        </div>
    </div>
</div>
