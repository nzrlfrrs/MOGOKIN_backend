<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    options: { type: Array, required: true },
    placeholder: { type: String, default: 'Pilih opsi...' },
    id: { type: String, default: '' },
    name: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    ariaLabel: { type: String, default: '' },
    minWidth: { type: String, default: '150px' },
    maxWidth: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'change']);

const isOpen = ref(false);
const highlightedIndex = ref(-1);
const triggerRef = ref(null);
const menuRef = ref(null);
const menuStyle = ref({});
const opensUpward = ref(false);

const normalizedOptions = computed(() =>
    props.options.map((opt) => {
        if (opt !== null && typeof opt === 'object') {
            return {
                value: opt.value ?? '',
                label: String(opt.label ?? opt.value ?? ''),
                disabled: Boolean(opt.disabled),
            };
        }
        return {
            value: opt,
            label: String(opt),
            disabled: false,
        };
    }),
);

const selectedOption = computed(() =>
    normalizedOptions.value.find((opt) => String(opt.value) === String(props.modelValue)) ?? null,
);

const displayLabel = computed(() => selectedOption.value?.label || props.placeholder);
const isPlaceholder = computed(() => !selectedOption.value || String(selectedOption.value.value) === '');

function updateMenuPosition() {
    if (!triggerRef.value) return;
    const rect = triggerRef.value.getBoundingClientRect();
    const viewportHeight = window.innerHeight;
    const viewportWidth = window.innerWidth;

    if (isOpen.value && (rect.bottom <= 0 || rect.top >= viewportHeight)) {
        closeMenu(false);
        return;
    }

    const estimatedMenuHeight = Math.min(280, normalizedOptions.value.length * 40 + 16);
    const spaceBelow = viewportHeight - rect.bottom;
    const spaceAbove = rect.top;

    const flipUp = spaceBelow < estimatedMenuHeight && spaceAbove > spaceBelow;
    opensUpward.value = flipUp;

    const width = Math.max(rect.width, 180);
    const clampedLeft = Math.max(12, Math.min(rect.left, viewportWidth - width - 12));

    const style = {
        position: 'fixed',
        left: `${clampedLeft}px`,
        width: `${Math.min(width, viewportWidth - 24)}px`,
        zIndex: 10050,
    };

    if (flipUp) {
        style.bottom = `${viewportHeight - rect.top + 6}px`;
        style.maxHeight = `${Math.max(140, Math.min(280, spaceAbove - 16))}px`;
    } else {
        style.top = `${rect.bottom + 6}px`;
        style.maxHeight = `${Math.max(140, Math.min(280, spaceBelow - 16))}px`;
    }

    menuStyle.value = style;
}

function openMenu() {
    if (props.disabled) return;
    updateMenuPosition();
    isOpen.value = true;
    const currentIdx = normalizedOptions.value.findIndex(
        (opt) => String(opt.value) === String(props.modelValue),
    );
    highlightedIndex.value = currentIdx >= 0 ? currentIdx : 0;
    nextTick(() => {
        updateMenuPosition();
        scrollHighlightedIntoView();
    });
}

function closeMenu(focusTrigger = false) {
    if (!isOpen.value) return;
    isOpen.value = false;
    highlightedIndex.value = -1;
    if (focusTrigger) {
        nextTick(() => triggerRef.value?.focus({ preventScroll: true }));
    }
}

function toggleMenu() {
    if (isOpen.value) {
        closeMenu();
    } else {
        openMenu();
    }
}

function selectOption(opt) {
    if (!opt || opt.disabled) return;
    emit('update:modelValue', opt.value);
    emit('change', opt.value);
    closeMenu(true);
}

function scrollHighlightedIntoView() {
    const menu = menuRef.value;
    if (!menu || highlightedIndex.value < 0) return;
    const el = menu.querySelector(`[data-option-index="${highlightedIndex.value}"]`);
    if (!el) return;
    // Hanya gulir di dalam listbox dropdown, jangan pernah menggulir window/halaman.
    const menuRect = menu.getBoundingClientRect();
    const elRect = el.getBoundingClientRect();
    const pad = 6;
    if (elRect.top < menuRect.top + pad) {
        menu.scrollTop -= (menuRect.top + pad) - elRect.top;
    } else if (elRect.bottom > menuRect.bottom - pad) {
        menu.scrollTop += elRect.bottom - (menuRect.bottom - pad);
    }
}

function moveHighlight(step) {
    const count = normalizedOptions.value.length;
    if (count === 0) return;
    let next = highlightedIndex.value;
    for (let i = 0; i < count; i++) {
        next = (next + step + count) % count;
        if (!normalizedOptions.value[next].disabled) {
            highlightedIndex.value = next;
            nextTick(scrollHighlightedIntoView);
            return;
        }
    }
}

function onTriggerKeydown(event) {
    if (props.disabled) return;

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        if (!isOpen.value) {
            openMenu();
        } else {
            moveHighlight(1);
        }
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        if (!isOpen.value) {
            openMenu();
        } else {
            moveHighlight(-1);
        }
    } else if (event.key === 'Home' && isOpen.value) {
        event.preventDefault();
        highlightedIndex.value = 0;
        nextTick(scrollHighlightedIntoView);
    } else if (event.key === 'End' && isOpen.value) {
        event.preventDefault();
        highlightedIndex.value = Math.max(0, normalizedOptions.value.length - 1);
        nextTick(scrollHighlightedIntoView);
    } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        if (!isOpen.value) {
            openMenu();
        } else if (highlightedIndex.value >= 0) {
            selectOption(normalizedOptions.value[highlightedIndex.value]);
        }
    } else if (event.key === 'Escape' && isOpen.value) {
        event.preventDefault();
        event.stopPropagation();
        closeMenu(true);
    } else if (event.key === 'Tab' && isOpen.value) {
        closeMenu(false);
    }
}

function onDocumentPointerDown(event) {
    if (!isOpen.value) return;
    const target = event.target;
    if (triggerRef.value?.contains(target) || menuRef.value?.contains(target)) {
        return;
    }
    closeMenu(false);
}

function onViewportChange(event) {
    if (!isOpen.value) return;
    if (event?.type === 'scroll' && menuRef.value && event.target === menuRef.value) {
        return;
    }
    updateMenuPosition();
}

watch(
    () => props.options,
    () => {
        if (isOpen.value) {
            nextTick(updateMenuPosition);
        }
    },
    { deep: true },
);

onMounted(() => {
    document.addEventListener('pointerdown', onDocumentPointerDown);
    window.addEventListener('resize', onViewportChange);
    window.addEventListener('scroll', onViewportChange, true);
});

onUnmounted(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown);
    window.removeEventListener('resize', onViewportChange);
    window.removeEventListener('scroll', onViewportChange, true);
});
</script>

<template>
    <div
        class="admin-select-wrapper"
        :style="{ minWidth: minWidth || undefined, maxWidth: maxWidth || undefined }"
    >
        <input v-if="name" type="hidden" :name="name" :value="modelValue">
        <button
            :id="id || undefined"
            ref="triggerRef"
            type="button"
            class="admin-select-trigger"
            :class="{
                'admin-select-trigger--open': isOpen,
                'admin-select-trigger--placeholder': isPlaceholder,
            }"
            role="combobox"
            :aria-expanded="isOpen ? 'true' : 'false'"
            aria-haspopup="listbox"
            :aria-label="ariaLabel || undefined"
            :aria-required="required ? 'true' : undefined"
            :disabled="disabled"
            @click="toggleMenu"
            @keydown="onTriggerKeydown"
        >
            <span class="admin-select-value">{{ displayLabel }}</span>
            <svg
                class="admin-select-chevron"
                :class="{ 'admin-select-chevron--open': isOpen }"
                width="16"
                height="16"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <polyline points="6 9 12 15 18 9" />
            </svg>
        </button>

        <Teleport to="body">
            <Transition :name="opensUpward ? 'admin-select-pop-up' : 'admin-select-pop'">
                <div
                    v-if="isOpen"
                    ref="menuRef"
                    class="admin-select-menu"
                    role="listbox"
                    :style="menuStyle"
                >
                    <button
                        v-for="(opt, idx) in normalizedOptions"
                        :key="`${opt.value}-${idx}`"
                        type="button"
                        role="option"
                        :data-option-index="idx"
                        :aria-selected="String(opt.value) === String(modelValue) ? 'true' : 'false'"
                        :disabled="opt.disabled"
                        class="admin-select-option"
                        :class="{
                            'admin-select-option--selected': String(opt.value) === String(modelValue),
                            'admin-select-option--highlighted': idx === highlightedIndex,
                        }"
                        @mouseenter="highlightedIndex = idx"
                        @click="selectOption(opt)"
                    >
                        <span class="admin-select-option-label">{{ opt.label }}</span>
                        <svg
                            v-if="String(opt.value) === String(modelValue)"
                            class="admin-select-check"
                            width="15"
                            height="15"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.4"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <polyline points="20 6 9 17 4 12" />
                        </svg>
                    </button>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.admin-select-wrapper {
    position: relative;
    width: 100%;
}

.admin-select-trigger {
    width: 100%;
    min-height: 40px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 9px 12px 9px 14px;
    border-radius: 10px;
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    background-color: var(--color-neutral-0, #ffffff);
    color: var(--color-navy, #0b1b33);
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    line-height: 1.35;
    text-align: left;
    cursor: pointer;
    transition: border-color 150ms ease-out, box-shadow 150ms ease-out, background-color 150ms ease-out;
}

.admin-select-trigger:hover:not(:disabled) {
    border-color: var(--color-neutral-300, #cbd5e1);
    background-color: #fcfdff;
}

.admin-select-trigger:focus-visible,
.admin-select-trigger--open {
    outline: none;
    border-color: var(--color-navy, #0b1b33);
    box-shadow: 0 0 0 3px rgba(11, 27, 51, 0.1);
}

.admin-select-trigger:disabled {
    opacity: 0.55;
    cursor: not-allowed;
    background-color: var(--color-neutral-100, #f1f5f9);
}

.admin-select-trigger--placeholder .admin-select-value {
    color: var(--color-neutral-500, #64748b);
    font-weight: 400;
}

.admin-select-value {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.admin-select-chevron {
    flex-shrink: 0;
    color: var(--color-neutral-500, #64748b);
    transition: transform 180ms cubic-bezier(0.2, 0, 0, 1), color 150ms ease-out;
}

.admin-select-chevron--open {
    transform: rotate(180deg);
    color: var(--color-navy, #0b1b33);
}
</style>

<style>
.admin-select-menu {
    position: fixed;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 6px;
    border-radius: 12px;
    border: 1px solid var(--color-neutral-200, #e2e8f0);
    background-color: #ffffff;
    box-shadow: 0 14px 32px -8px rgba(11, 27, 51, 0.18), 0 4px 12px -4px rgba(11, 27, 51, 0.08);
    transform-origin: top center;
}

.admin-select-option {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 9px 11px;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: var(--color-navy, #0b1b33);
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    line-height: 1.35;
    text-align: left;
    cursor: pointer;
    transition: background-color 120ms ease-out, color 120ms ease-out;
}

.admin-select-option:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.admin-select-option--highlighted {
    background-color: var(--color-neutral-100, #f1f5f9);
}

.admin-select-option--selected {
    background-color: #eff6ff;
    color: var(--color-navy, #0b1b33);
    font-weight: 700;
}

.admin-select-option--selected.admin-select-option--highlighted {
    background-color: #dbeafe;
}

.admin-select-option-label {
    flex: 1;
    min-width: 0;
    word-break: break-word;
}

.admin-select-check {
    flex-shrink: 0;
    color: var(--color-brand-red, #e11d2e);
}

.admin-select-pop-enter-active,
.admin-select-pop-leave-active {
    transform-origin: top center;
}

.admin-select-pop-up-enter-active,
.admin-select-pop-up-leave-active {
    transform-origin: bottom center;
}

.admin-select-pop-enter-active,
.admin-select-pop-up-enter-active {
    transition: opacity 180ms cubic-bezier(0.2, 0, 0, 1), transform 180ms cubic-bezier(0.2, 0, 0, 1);
}

.admin-select-pop-leave-active,
.admin-select-pop-up-leave-active {
    transition: opacity 120ms ease-out, transform 120ms ease-out;
}

.admin-select-pop-enter-from,
.admin-select-pop-leave-to {
    opacity: 0;
    transform: translateY(-6px) scale(0.97);
}

.admin-select-pop-up-enter-from,
.admin-select-pop-up-leave-to {
    opacity: 0;
    transform: translateY(6px) scale(0.97);
}

@media (prefers-reduced-motion: reduce) {
    .admin-select-pop-enter-active,
    .admin-select-pop-leave-active,
    .admin-select-pop-up-enter-active,
    .admin-select-pop-up-leave-active {
        transition: opacity 100ms ease-out;
    }

    .admin-select-pop-enter-from,
    .admin-select-pop-leave-to,
    .admin-select-pop-up-enter-from,
    .admin-select-pop-up-leave-to {
        transform: none;
    }
}
</style>
