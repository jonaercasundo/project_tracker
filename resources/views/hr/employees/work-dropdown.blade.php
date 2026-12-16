@php($current = old($name, $employee->{$name}) ?? '')
<div class="relative min-w-0" x-data="{
    options: @js($options),

    open: false, query: '', active: -1,
    get matches() {
        return this.options.filter(item => item.toLowerCase().includes(this.query.trim().toLowerCase()))
    },
    show() {
        if (this.open) return
        this.query = ''
        this.active = -1
        this.open = true
        this.$nextTick(() => { this.$refs.list.scrollTop = 0 })
    },
    move(step) {
        this.show()
        const count = this.matches.length
        if (!count) return
        this.active = this.active < 0 ? (step > 0 ? 0 : count - 1) : (this.active + step + count) % count
        this.$nextTick(() => document.getElementById('{{ $name }}-option-' + this.active)?.scrollIntoView({block: 'nearest'}))
    },
    choose(item) {
        this.department = item
        this.$refs.input.focus()
        this.open = false
    }
}" @click.outside="open = false" @focusout="if (!$el.contains($event.relatedTarget)) open = false">
    <label for="work-{{ $name }}">{{ $label }}</label>
    <div class="relative mt-1">
        <input id="work-{{ $name }}" x-ref="input" x-model="department" name="{{ $name }}" value="{{ $current }}"
               maxlength="100" autocomplete="off" placeholder="Select or type a {{ $name }}"
               role="combobox" aria-autocomplete="list" aria-controls="{{ $name }}-options"
               :aria-expanded="open.toString()" :aria-activedescendant="open && active >= 0 ? '{{ $name }}-option-' + active : null"
               @focus="show()" @click="show()" @input="query = $event.target.value; active = -1; open = true; $refs.list.scrollTop = 0"
               @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
               @keydown.enter="if (open) { $event.preventDefault(); choose(matches[active] ?? department.trim()) }"
               @keydown.escape.stop="open = false" @keydown.tab="open = false"
               class="block w-full rounded-xl border-slate-200 bg-white pr-10 text-sm font-normal text-slate-900 placeholder-slate-400 focus:border-blue-500 focus:ring-blue-500">
        <button type="button" tabindex="-1" aria-label="Toggle {{ $name }} options" :aria-expanded="open.toString()"
                @mousedown.prevent @click="if (open) { open = false } else { $refs.input.focus(); show() }"
                class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-500 hover:text-blue-700">
            <svg aria-hidden="true" class="h-4 w-4 transition-transform" :class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
        </button>
    </div>
    <div x-cloak x-show="open" x-transition.opacity.duration.100ms class="absolute left-0 top-full z-40 mt-1 w-full rounded-xl border border-slate-200 bg-white p-1 shadow-lg">
        <ul id="{{ $name }}-options" role="listbox" aria-label="{{ $label }}" x-ref="list" class="max-h-48 overflow-y-auto">
            <template x-for="(item, index) in matches" :key="item">
                <li role="option" :id="'{{ $name }}-option-' + index" :aria-selected="(item === department).toString()"
                    @mousedown.prevent @click="choose(item)" @mousemove="active = index"
                    class="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm"
                    :class="[active === index ? 'bg-blue-50 text-blue-700' : 'text-slate-700', item === department ? 'font-semibold' : 'font-normal']">
                    <span class="min-w-0 break-words" x-text="item"></span>
                    <svg x-show="item === department" aria-hidden="true" class="h-4 w-4 shrink-0 text-blue-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                </li>
            </template>
        </ul>
        <p x-show="!matches.length" role="status" class="px-3 py-2 text-xs font-normal text-slate-500">New {{ $name }}. Save the employee to reuse it.</p>
    </div>
</div>
