/**
 * File JS Globale dell'applicazione
 */

document.addEventListener('DOMContentLoaded', () => {
    // Gestione globale per la formattazione di input numerici associando la classe 'format-number'
    // Inietta separatori di migliaia automaticamente usando il punto (.) per i crediti di gioco
    document.addEventListener('input', function(e) {
        if (e.target && e.target.classList.contains('format-number')) {
            let cleanValue = e.target.value.replace(/\D/g, ''); 
            if (cleanValue !== '') {
                // Rimuoviamo gli zeri iniziali e formattiamo con una regex universale
                const numericValue = parseInt(cleanValue, 10).toString();
                e.target.value = numericValue.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
            } else {
                e.target.value = '';
            }

            // Aggiorna il campo hidden se data-target è specificato
            const targetSelector = e.target.getAttribute('data-target');
            if (targetSelector) {
                const hiddenInput = document.querySelector(targetSelector);
                if (hiddenInput) {
                    hiddenInput.value = cleanValue; // Invia sempre il valore pulito
                }
            }
        }
    });

    // --- Global Modal Safety Net ---
    // Ensure all modals default to static backdrop (no close on outside click)
    document.addEventListener('show.bs.modal', function(e) {
        const modalEl = e.target;
        if (!modalEl.classList.contains('modal')) return;
        // Force static backdrop unless explicitly set to false
        if (modalEl.dataset.bsBackdrop !== 'false') {
            const instance = bootstrap.Modal.getInstance(modalEl) || bootstrap.Modal.getOrCreateInstance(modalEl);
            if (instance && instance._config) {
                instance._config.backdrop = 'static';
            }
        }
    });

    // Clean up orphaned modal backdrops when any modal is hidden
    document.addEventListener('hidden.bs.modal', function(e) {
        setTimeout(function() {
            const openModals = document.querySelectorAll('.modal.show');
            if (openModals.length === 0) {
                document.querySelectorAll('.modal-backdrop').forEach(function(backdrop) {
                    backdrop.remove();
                });
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            }
        }, 150);
    });
});