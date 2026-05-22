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

    // Possiamo aggiungere altre inizializzazioni globali qui
});