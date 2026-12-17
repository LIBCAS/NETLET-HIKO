@props([
    'scope' => 'tenant',
    'resourceType',
    'resourceId' => null,
    'redirectUrl' => '/',
    'readOnlyOnDeny' => true,
    'formId' => null,
    'allowTakeover' => true,
])

@php
    $lockConfig = [
        'scope' => $scope,
        'resource_type' => $resourceType,
        'resource_id' => $resourceId,
        'redirect_url' => $redirectUrl,
        'read_only_on_deny' => (bool) $readOnlyOnDeny,
        'form_id' => $formId,
        'allow_takeover' => (bool) $allowTakeover,
        'acquire_url' => route('page-locks.acquire'),
        'heartbeat_url' => route('page-locks.heartbeat'),
        'release_url' => route('page-locks.release'),
        'heartbeat_ms' => (int) config('page_locks.heartbeat_seconds', 15) * 1000,
        'messages' => [
            'page_lock_lost_redirecting' => __('hiko.page_lock_lost_redirecting'),
            'page_lock_not_owned' => __('hiko.page_lock_not_owned'),
            'page_lock_read_only_mode' => __('hiko.page_lock_read_only_mode'),
            'page_lock_service_unavailable' => __('hiko.page_lock_service_unavailable'),
            'page_lock_takeover_confirm' => __('hiko.page_lock_takeover_confirm'),
            'page_lock_takeover_success' => __('hiko.page_lock_takeover_success'),
        ],
    ];
@endphp
<div data-page-lock="{{ json_encode($lockConfig) }}" hidden></div>
