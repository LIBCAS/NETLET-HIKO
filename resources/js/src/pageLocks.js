document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-page-lock]').forEach(element => {
        const config = JSON.parse(element.dataset.pageLock);
        config.csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        if (!config.resource_type) {
            return;
        }

        let heartbeatTimer = null;
        let isReadOnly = false;
        let lostHandled = false;
        let recovering = false;
        let isSubmitting = false;
        let heartbeatInFlight = false;
        let initializationComplete = false;

        const holderName = (lock) => lock?.locked_by_user_name || lock?.locked_by_user_email || 'Unknown user';

        const postJson = async (url, payload) => {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            return response.json();
        };

        const showReadOnlyBanner = (message) => {
            const banner = document.createElement('div');
            banner.className = 'mb-4 rounded-md bg-yellow-100 border border-yellow-300 p-3 text-sm text-yellow-900';
            banner.textContent = message;

            const main = document.querySelector('main .container');
            if (main) {
                main.insertBefore(banner, main.firstChild);
            }
        };

        const applyReadOnly = () => {
            isReadOnly = true;
            if (config.form_id) document.querySelector(`#${config.form_id} fieldset[data-lock-pending]`)?.removeAttribute('disabled');
            const interactive = document.querySelectorAll(config.form_id ? `#${config.form_id} input, #${config.form_id} textarea, #${config.form_id} select, #${config.form_id} button` : 'form input, form textarea, form select, form button');
            interactive.forEach((el) => {
                if (el.type === 'hidden') {
                    return;
                }
                if (el.matches('textarea') && config.form_id) el.readOnly = true;
                else el.disabled = true;
            });
            document.querySelectorAll('[wire\\:click], [wire\\:submit]').forEach((el) => {
                el.style.pointerEvents = 'none';
                el.style.opacity = '0.6';
            });
        };

        const handleServiceUnavailable = () => {
            const message = config.messages.page_lock_service_unavailable;
            if (window.flashError) {
                window.flashError(message, false);
            }
            if (config.read_only_on_deny) {
                applyReadOnly();
                showReadOnlyBanner(message);
            } else {
                window.location.href = config.redirect_url;
            }
        };

        const handleLost = (payload) => {
            if (lostHandled) {
                return;
            }
            lostHandled = true;

            if (heartbeatTimer) {
                clearInterval(heartbeatTimer);
            }

            const message = payload?.lock
                ? config.messages.page_lock_lost_redirecting + ' ' + holderName(payload.lock)
                : config.messages.page_lock_not_owned;
            if (window.flashError) {
                window.flashError(message, false);
            }
            alert(message);

            setTimeout(() => {
                window.location.href = config.redirect_url;
            }, 3000);
        };

        const attemptRecover = async () => {
            if (recovering || isReadOnly) {
                return true;
            }

            recovering = true;

            try {
                const reacquire = await acquire(false);

                if (reacquire?.acquired) {
                    return true;
                }

                if (reacquire?.status === 'locked') {
                    handleLost(reacquire);
                }

                return false;
            } catch (e) {
                return false;
            } finally {
                recovering = false;
            }
        };

        const startHeartbeat = () => {
            if (heartbeatTimer || isReadOnly) {
                return;
            }

            heartbeatTimer = setInterval(sendHeartbeat, config.heartbeat_ms);
        };

        const sendHeartbeat = async () => {
            if (!initializationComplete || heartbeatInFlight || isReadOnly || lostHandled || isSubmitting) {
                return;
            }

            heartbeatInFlight = true;
            try {
                const res = await postJson(config.heartbeat_url, {
                    scope: config.scope,
                    resource_type: config.resource_type,
                    resource_id: config.resource_id,
                });

                if (!res.ok) {
                    if (res.status === 'missing' || res.status === 'expired') {
                        const recovered = await attemptRecover();
                        if (!recovered && !lostHandled) {
                            handleServiceUnavailable();
                        }
                        return;
                    }
                    handleLost(res);
                }
            } catch (e) {
                // A later heartbeat or foreground event will retry
            } finally {
                heartbeatInFlight = false;
            }
        };

        const acquire = async (force = false) => {
            return postJson(config.acquire_url, {
                scope: config.scope,
                resource_type: config.resource_type,
                resource_id: config.resource_id,
                force,
            });
        };

        const initLock = async () => {
            try {
                const res = await acquire(false);

                if (res.acquired) {
                    if (config.form_id) document.querySelector(`#${config.form_id} fieldset[data-lock-pending]`)?.removeAttribute('disabled');
                    startHeartbeat();
                    return;
                }

                 if (res.status !== 'locked') {
                    const message = config.messages.page_lock_service_unavailable;
                    if (window.flashError) {
                        window.flashError(message, false);
                    }
                    if (config.read_only_on_deny) {
                        applyReadOnly();
                        showReadOnlyBanner(message);
                    } else {
                        window.location.href = config.redirect_url;
                    }
                    return;
                }

                const message = config.messages.page_lock_takeover_confirm + ' ' + holderName(res.lock);
                const shouldTakeOver = config.allow_takeover && confirm(message);

                if (shouldTakeOver) {
                    const takeover = await acquire(true);
                    if (takeover.acquired) {
                        if (window.flashInfo) {
                            window.flashInfo(config.messages.page_lock_takeover_success);
                        }
                        startHeartbeat();
                        return;
                    }
                }

                if (config.read_only_on_deny) {
                    applyReadOnly();
                    showReadOnlyBanner(config.messages.page_lock_read_only_mode + ' ' + holderName(res.lock));
                } else {
                    window.location.href = config.redirect_url;
                }
            } catch (e) {
                handleServiceUnavailable();
            } finally {
                initializationComplete = true;
            }
        };

        const release = () => {
            if (isReadOnly || isSubmitting) {
                return;
            }
            fetch(config.release_url, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    scope: config.scope,
                    resource_type: config.resource_type,
                    resource_id: config.resource_id,
                }),
            }).catch(() => {});
        };

        document.addEventListener('submit', (event) => {
            if (event.target instanceof HTMLFormElement && (!config.form_id || event.target.id === config.form_id)) {
                if (config.form_id && (!initializationComplete || isReadOnly || lostHandled)) {
                    event.preventDefault();
                    return;
                }
                isSubmitting = true;
            }
        }, true);

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                sendHeartbeat();
            }
        });
        window.addEventListener('focus', sendHeartbeat);
        window.addEventListener('pageshow', sendHeartbeat);

        window.addEventListener('pagehide', release);
        window.addEventListener('beforeunload', release);

        initLock();

    });
});
