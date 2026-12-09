{{-- Entries made offline: the waiting list, and the form to add or correct one.
     Inside an x-data="offlineQueue" (app sheet) or x-data="offlinePage" (offline page). --}}
<div class="space-y-3" data-testid="offline-queue">
    <template x-if="editing === null">
        <div class="space-y-3">
            <p x-show="items.length === 0" class="text-sm text-muted">{{ __('offline.queue_empty') }}</p>
            <ul x-show="items.length > 0" class="divide-y divide-line">
                <template x-for="item in items" :key="item.id">
                    <li class="py-3" data-testid="offline-item">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium" x-text="label(item)"></p>
                                <p class="text-xs text-muted"><span x-text="date(item)"></span><span x-show="spaceName(item)"> · <span x-text="spaceName(item)"></span></span></p>
                            </div>
                            <p class="amount shrink-0 font-semibold" x-bind:class="item.data.type === 'income' ? 'text-accent' : ''" x-text="amount(item)"></p>
                        </div>
                        <p class="mt-1 text-xs" x-bind:class="item.status ? 'text-danger' : 'text-muted'" data-testid="offline-item-status">
                            <span x-text="isAttention(item) ? @js(__('offline.to_fix')) : (isRefused(item) ? @js(__('offline.refused')) : @js(__('offline.waiting')))"></span><span x-show="item.error" x-text="' · ' + item.error"></span>
                        </p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button type="button" x-show="isAttention(item)" x-on:click="openForm(item.ws, item)" class="min-h-11 rounded-[12px] bg-elevated px-3 text-sm font-medium hover:bg-line" data-testid="offline-item-edit">{{ __('offline.edit') }}</button>
                            <button type="button" x-on:click="remove(item)" class="min-h-11 rounded-[12px] px-3 text-sm hover:bg-elevated"
                                    x-bind:class="confirmId === item.id ? 'bg-danger/15 text-danger font-semibold' : 'text-muted'"
                                    x-text="confirmId === item.id ? @js(__('offline.remove_confirm')) : @js(__('offline.remove'))" data-testid="offline-item-remove"></button>
                        </div>
                    </li>
                </template>
            </ul>
            <x-button type="button" variant="secondary" class="w-full" x-show="! isPage && store.online && items.some((i) => ! i.status)"
                      x-on:click="syncNow()" x-bind:disabled="store.syncing" data-testid="offline-send-now">
                <span x-show="! store.syncing">{{ __('offline.send_now') }}</span>
                <span x-show="store.syncing" x-cloak>{{ __('offline.sending') }}</span>
            </x-button>
        </div>
    </template>

    <template x-if="editing !== null">
        <form x-on:submit.prevent="saveForm()" class="space-y-4" novalidate data-testid="offline-form">
            <p class="flex items-start gap-2 rounded-[12px] bg-warning/10 border border-warning/40 p-3 text-sm">
                <x-icon name="globe" class="mt-0.5 size-4 shrink-0 text-warning" /> <span>{{ __('offline.form_help') }}</span>
            </p>
            <div class="grid grid-cols-2 gap-1 rounded-[12px] bg-elevated p-1 text-sm" role="group" aria-label="{{ __('ledger.type') }}">
                <button type="button" x-on:click="form.type = 'expense'; form.category = ''" class="min-h-11 rounded-[10px] py-2 font-medium"
                        x-bind:class="form.type === 'expense' ? 'bg-card text-fg' : 'text-muted'" x-bind:aria-pressed="form.type === 'expense'">{{ __('ledger.expense') }}</button>
                <button type="button" x-on:click="form.type = 'income'; form.category = ''" class="min-h-11 rounded-[10px] py-2 font-medium"
                        x-bind:class="form.type === 'income' ? 'bg-card text-accent' : 'text-muted'" x-bind:aria-pressed="form.type === 'income'">{{ __('ledger.income') }}</button>
            </div>
            <div>
                <label for="off_amount" class="block text-sm font-medium">{{ __('finance.amount') }} (<span x-text="form.currency"></span>)</label>
                <input id="off_amount" data-offline-amount x-model="form.amount" inputmode="decimal" autocomplete="off" placeholder="0,00"
                       class="amount mt-1 block h-12 w-full rounded-[12px] border border-line bg-surface px-3 text-xl font-semibold">
                <p class="mt-1 text-xs text-muted">{{ __('ledger.amount_hint') }}</p>
            </div>
            <div>
                <label for="off_category" class="block text-sm font-medium">{{ __('ledger.category') }}</label>
                <template x-if="categories().length > 0">
                    <select id="off_category" x-model="form.category" class="mt-1 block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                        <option value="">—</option>
                        <template x-for="c in categories()" :key="c.id">
                            <option x-bind:value="c.id" x-bind:selected="c.id === form.category" x-text="c.name"></option>
                        </template>
                    </select>
                </template>
                <p x-show="categories().length === 0" class="mt-1 text-sm text-muted">{{ __('offline.no_categories') }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <template x-if="picker && picker.shared">
                    <div>
                        <label for="off_member" class="block text-sm font-medium">{{ __('ledger.member') }}</label>
                        <select id="off_member" x-model="form.member" class="mt-1 block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                            <option x-bind:value="'shared'" x-bind:selected="form.member === 'shared'">{{ __('finance.shared') }}</option>
                            <template x-for="m in picker.members" :key="m.id">
                                <option x-bind:value="m.id" x-bind:selected="m.id === form.member" x-text="m.name"></option>
                            </template>
                        </select>
                    </div>
                </template>
                <template x-if="picker && picker.split && form.type === 'expense'">
                    <div>
                        <label for="off_paid_by" class="block text-sm font-medium">{{ __('ledger.paid_by') }}</label>
                        <select id="off_paid_by" x-model="form.paid_by" class="mt-1 block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                            <option value="joint" x-bind:selected="form.paid_by === 'joint'">{{ __('ledger.joint_account') }}</option>
                            <template x-for="m in picker.members" :key="m.id">
                                <option x-bind:value="m.id" x-bind:selected="m.id === form.paid_by" x-text="m.name"></option>
                            </template>
                        </select>
                    </div>
                </template>
                <div>
                    <label for="off_date" class="block text-sm font-medium">{{ __('ledger.date') }}</label>
                    <input id="off_date" type="date" x-model="form.occurred_on" x-bind:min="picker ? picker.start : null" class="mt-1 block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                </div>
            </div>
            <div>
                <label for="off_description" class="block text-sm font-medium">{{ __('ledger.description') }}</label>
                <input id="off_description" x-model="form.description" maxlength="140" class="mt-1 block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
            </div>
            <p x-show="error" x-text="error" class="text-sm text-danger" role="alert" data-testid="offline-form-error"></p>
            <div class="grid grid-cols-2 gap-3">
                <x-button type="button" variant="secondary" x-on:click="closeForm()">{{ __('common.cancel') }}</x-button>
                <x-button data-testid="offline-form-save">{{ __('offline.save_device') }}</x-button>
            </div>
        </form>
    </template>
</div>
