{{-- Offline mode: what this page lets the device keep (resources/js/offline/index.js).
     page = the offline page · guest = seen logged out (figures erased) ·
     user = keep the space's figures, send waiting entries · off = mode switched off (figures erased, still send).
     Never breaks a page: without a database (maintenance, installer) nothing is said. --}}
@php
    $offlineMeta = null;
    try {
        if ($offlinePage ?? false) {
            $offlineMeta = ['mode' => 'page'];
        } elseif (! ($offlineUser = auth()->user())) {
            $offlineMeta = ['mode' => 'guest'];
        } elseif (\App\Modules\Shared\Support\Installed::offlineSync() && $offlineUser->hasVerifiedEmail()) {
            $offlineOn = feature_enabled('offline');
            $offlineWs = $offlineOn ? ($offlineWs ?? null) : null;
            $offlineMeta = array_filter([
                'mode' => $offlineOn ? 'user' : 'off',
                'owner' => \App\Modules\Offline\OfflineOwner::of($offlineUser),
                'sync' => route('workspace.offline.sync', '__WS__'),
                'ws' => $offlineWs?->public_id,
                'snapshot' => $offlineWs ? route('workspace.offline.snapshot', $offlineWs) : null,
                'fresh' => $offlineWs && session()->has('toast') ? '1' : null,
                'spaces' => $offlineOn && isset($offlineSpaces) ? $offlineSpaces->pluck('public_id')->join(',') : null,
            ], fn ($v) => $v !== null);
        }
    } catch (\Throwable) {
        $offlineMeta = null;
    }
@endphp
@if ($offlineMeta)
    <meta name="mbw-offline" content="{{ $offlineMeta['mode'] }}" @foreach (\Illuminate\Support\Arr::except($offlineMeta, 'mode') as $k => $v) data-{{ $k }}="{{ $v }}" @endforeach>
    @if ($offlineMeta['mode'] !== 'guest')
        <script type="application/json" id="mbw-offline-text">@json(__('offline.js'))</script>
    @endif
@endif
