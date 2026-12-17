// Delegated listeners also support fields added or replaced by Livewire
let active = null;
let pinned = false;
let closeTimer;

function positionHelp() {
    if (!active?.isConnected) return;
    const trigger = active.querySelector('[data-field-help-trigger]');
    const tooltip = active.querySelector('[data-field-help-tooltip]');
    const rect = trigger.getBoundingClientRect();
    const margin = 12;
    const width = tooltip.offsetWidth;
    const height = tooltip.offsetHeight;
    tooltip.style.left = `${Math.max(margin, Math.min(rect.left, window.innerWidth - width - margin))}px`;
    const below = rect.bottom + 8;
    tooltip.style.top = `${Math.max(margin, Math.min(
        below + height <= window.innerHeight - margin ? below : rect.top - height - 8,
        window.innerHeight - height - margin,
    ))}px`;
}

function hideHelp() {
    clearTimeout(closeTimer);
    if (active) {
        active.querySelector('[data-field-help-tooltip]').hidden = true;
        active.querySelector('[data-field-help-trigger]').setAttribute('aria-expanded', 'false');
    }
    active = null;
    pinned = false;
}

function showHelp(wrapper) {
    clearTimeout(closeTimer);
    if (active !== wrapper) hideHelp();
    active = wrapper;
    wrapper.querySelector('[data-field-help-tooltip]').hidden = false;
    wrapper.querySelector('[data-field-help-trigger]').setAttribute('aria-expanded', 'true');
    positionHelp();
}

function scheduleHide(wrapper) {
    clearTimeout(closeTimer);
    closeTimer = setTimeout(() => {
        if (active === wrapper && !pinned && !wrapper.matches(':hover') && !wrapper.contains(document.activeElement)) hideHelp();
    }, 150);
}

document.addEventListener('mouseover', event => {
    const wrapper = event.target.closest('[data-field-help]');
    if (wrapper) showHelp(wrapper);
});
document.addEventListener('mouseout', event => {
    const wrapper = event.target.closest('[data-field-help]');
    if (wrapper && !wrapper.contains(event.relatedTarget)) scheduleHide(wrapper);
});
document.addEventListener('focusin', event => {
    const wrapper = event.target.closest('[data-field-help]');
    if (wrapper) showHelp(wrapper);
});
document.addEventListener('focusout', event => {
    const wrapper = event.target.closest('[data-field-help]');
    if (wrapper) scheduleHide(wrapper);
});
document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-field-help-trigger]');
    if (trigger) {
        const wrapper = trigger.closest('[data-field-help]');
        if (active === wrapper && pinned) hideHelp();
        else { showHelp(wrapper); pinned = true; }
    } else if (active && !active.contains(event.target)) hideHelp();
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && active) {
        hideHelp();
        event.preventDefault();
    }
});
window.addEventListener('resize', positionHelp);
document.addEventListener('scroll', positionHelp, true);

function associateInputs() {
    document.querySelectorAll('[data-field-help-target]').forEach(wrapper => {
        const input = document.getElementById(wrapper.dataset.fieldHelpTarget);
        const tooltip = wrapper.querySelector('[data-field-help-tooltip]');
        if (!input || !tooltip) return;
        const ids = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && document.getElementById(id));
        if (!ids.includes(tooltip.id)) input.setAttribute('aria-describedby', [...ids, tooltip.id].join(' '));
    });
    if (active && !active.isConnected) hideHelp();
}
document.addEventListener('DOMContentLoaded', () => {
    associateInputs();
    new MutationObserver(associateInputs).observe(document.body, { childList: true, subtree: true });
});
