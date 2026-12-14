{{-- One dialog per page, filled by app.js for every form marked data-confirm. --}}
<dialog id="confirm-dialog" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-text"
        data-delete-title="{{ __('common.dialog.delete_title') }}" data-delete-action="{{ __('common.dialog.delete_action') }}"
        data-neutral-title="{{ __('common.dialog.title') }}" data-neutral-action="{{ __('common.dialog.action') }}"
        class="confirm-dialog m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-line bg-card p-0 text-fg shadow-2xl">
    <div class="p-6">
        <span class="confirm-icon mb-4 flex size-12 items-center justify-center rounded-full"><x-icon name="alert" class="size-6" /></span>
        <h2 id="confirm-dialog-title" data-confirm-title class="font-display text-xl font-semibold"></h2>
        <p id="confirm-dialog-text" data-confirm-text class="mt-2 whitespace-pre-line text-sm text-muted"></p>
        <div class="mt-6 grid grid-cols-2 gap-3">
            <button type="button" autofocus data-confirm-cancel class="h-12 w-full rounded-lg border border-line-strong bg-card px-4 font-medium hover:bg-surface">{{ __('common.cancel') }}</button>
            <button type="button" data-confirm-accept class="confirm-accept min-h-12 rounded-lg px-4 font-semibold"></button>
        </div>
    </div>
</dialog>
