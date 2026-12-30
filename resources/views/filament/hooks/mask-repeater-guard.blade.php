<script>
    (function () {
        if (window.__ttcMaskRepeaterGuardInstalled) {
            return;
        }
        window.__ttcMaskRepeaterGuardInstalled = true;

        const MASK_SELECTOR = 'input[x-mask], input[x-mask\\:dynamic], input[x-mask\\:function]';

        const wrapUpdater = (el, fn) => {
            if (typeof fn !== 'function' || fn.__ttcMaskGuardedFn) {
                return fn;
            }

            const guarded = function (value) {
                // Prevent @alpinejs/mask from turning undefined into "" and writing it back
                // via el._x_model.set(""), which resurrects deleted Filament Repeater items.
                if (value === undefined || !el.isConnected) {
                    return;
                }

                return fn.call(this, value);
            };

            guarded.__ttcMaskGuardedFn = true;
            return guarded;
        };

        const guardMaskedInput = (el) => {
            if (!el || el.nodeType !== 1 || el.__ttcMaskGuarded) {
                return;
            }

            if (
                !el.hasAttribute('x-mask') &&
                !el.hasAttribute('x-mask:dynamic') &&
                !el.hasAttribute('x-mask:function')
            ) {
                return;
            }

            el.__ttcMaskGuarded = true;

            let currentUpdater = wrapUpdater(el, el._x_forceModelUpdate);

            try {
                Object.defineProperty(el, '_x_forceModelUpdate', {
                    configurable: true,
                    enumerable: true,
                    get() {
                        return currentUpdater;
                    },
                    set(nextFn) {
                        currentUpdater = wrapUpdater(el, nextFn);
                    },
                });
            } catch (error) {
                queueMicrotask(() => {
                    if (typeof el._x_forceModelUpdate === 'function' && !el._x_forceModelUpdate.__ttcMaskGuardedFn) {
                        el._x_forceModelUpdate = wrapUpdater(el, el._x_forceModelUpdate);
                    }
                });
            }
        };

        const scan = (root) => {
            if (!root || root.nodeType !== 1) {
                return;
            }

            if (root.matches && root.matches(MASK_SELECTOR)) {
                guardMaskedInput(root);
            }

            if (root.querySelectorAll) {
                root.querySelectorAll(MASK_SELECTOR).forEach(guardMaskedInput);
            }
        };

        document.addEventListener('alpine:init', () => {
            scan(document.body);

            if (window.Alpine && typeof window.Alpine.onElAdded === 'function') {
                window.Alpine.onElAdded((el) => scan(el));
            }
        });

        document.addEventListener('livewire:init', () => {
            if (!window.Livewire || typeof window.Livewire.hook !== 'function') {
                return;
            }

            window.Livewire.hook('morph.adding', ({ el }) => scan(el));
            window.Livewire.hook('morph.added', ({ el }) => scan(el));
            window.Livewire.hook('morphed', ({ el }) => scan(el));
        });

        document.addEventListener('livewire:navigated', () => scan(document.body));

        if (document.body) {
            scan(document.body);
        } else {
            document.addEventListener('DOMContentLoaded', () => scan(document.body));
        }
    })();
</script>
