<div class="row">
    <!-- Status Card -->
    <div class="col-12 col-md-4 mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-header">
                <h5 class="card-title mb-0">Statistiche DB</h5>
            </div>
            <div class="card-body">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Categorie
                        <span class="badge bg-primary rounded-pill" id="stat-categories"><?= $stats['categories'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Oggetti
                        <span class="badge bg-primary rounded-pill" id="stat-items"><?= $stats['items'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Commodities
                        <span class="badge bg-primary rounded-pill" id="stat-commodities"><?= $stats['commodities'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Star Systems
                        <span class="badge bg-primary rounded-pill" id="stat-star-systems"><?= $stats['star_systems'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Orbits
                        <span class="badge bg-primary rounded-pill" id="stat-orbits"><?= $stats['orbits'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Pianeti
                        <span class="badge bg-primary rounded-pill" id="stat-planets"><?= $stats['planets'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Moons
                        <span class="badge bg-primary rounded-pill" id="stat-moons"><?= $stats['moons'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Città
                        <span class="badge bg-primary rounded-pill" id="stat-cities"><?= $stats['cities'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Space Stations
                        <span class="badge bg-primary rounded-pill" id="stat-stations"><?= $stats['space_stations'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Outposts
                        <span class="badge bg-primary rounded-pill" id="stat-outposts"><?= $stats['outposts'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Factions
                        <span class="badge bg-primary rounded-pill" id="stat-factions"><?= $stats['factions'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Jurisdictions
                        <span class="badge bg-primary rounded-pill" id="stat-jurisdictions"><?= $stats['jurisdictions'] ?? 0 ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        Veicoli
                        <span class="badge bg-primary rounded-pill" id="stat-vehicles"><?= $stats['vehicles'] ?? 0 ?></span>
                    </li>
                    
                </ul>
            </div>
        </div>
    </div>

    <!-- Sync Interface -->
    <div class="col-12 col-md-8 mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-header">
                <h5 class="card-title mb-0">Azioni di Sincronizzazione</h5>
            </div>
            <div class="card-body">
                <div id="sync-alerts"></div>

                <div class="d-grid gap-2 mb-4">
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="star_systems">
                        <i class="bi bi-cloud-download"></i> Sincronizza Star Systems
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="orbits">
                        <i class="bi bi-cloud-download"></i> Sincronizza Orbits 
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="planets">
                        <i class="bi bi-cloud-download"></i> Sincronizza Pianeti
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="moons">
                        <i class="bi bi-cloud-download"></i> Sincronizza Moons
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="cities">
                        <i class="bi bi-cloud-download"></i> Sincronizza Città
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="space_stations">
                        <i class="bi bi-cloud-download"></i> Sincronizza Space Stations
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="outposts">
                        <i class="bi bi-cloud-download"></i> Sincronizza Outposts
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="factions">
                        <i class="bi bi-cloud-download"></i> Sincronizza Factions
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="jurisdictions">
                        <i class="bi bi-cloud-download"></i> Sincronizza Jurisdictions
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="vehicles">
                        <i class="bi bi-cloud-download"></i> Sincronizza Veicoli
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="commodities">
                        <i class="bi bi-cloud-download"></i> Sincronizza Commodities
                    </button>
                    <button class="btn btn-outline-primary btn-sync" data-endpoint="categories">
                        <i class="bi bi-cloud-download"></i> Sincronizza Categorie
                    </button>
                </div>

                <hr>

                <h6 class="mt-3">Sincronizza Oggetti per Categoria</h6>
                <form id="items-sync-form" class="mt-2 text-start">
                    <div class="input-group mb-3">
                        <input class="form-control" list="categories_list" id="category_search_input" required placeholder="Cerca categoria..." autocomplete="off">
                        <datalist id="categories_list">
                            <?php foreach ($categoriesNames as $cat): ?>
                                <option data-id="<?= htmlspecialchars((string)$cat->id) ?>" value="<?= htmlspecialchars($cat->name) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <button class="btn btn-primary" type="submit" id="btn-sync-items">
                            <i class="bi bi-cloud-download"></i> Sincronizza Oggetti
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    
    function setAlert(message, type) {
        const wrap = document.getElementById('sync-alerts');
        wrap.innerHTML = `<div class="alert alert-${type} alert-dismissible fade show" role="alert">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>`;
    }

    async function performSync(endpoint, params = {}) {
        let formData = new FormData();
        formData.append('endpoint', endpoint);
        for(let key in params) {
            formData.append(`params[${key}]`, params[key]);
        }
        
        try {
            const response = await fetch('/admin/uex/sync', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content
                }
            });
            const data = await response.json();
            
            if (data.success) {
                setAlert(data.message, 'success');
                // Could refresh stats by doing a fetch, or just rely on user reloading to see counts
            } else {
                setAlert(data.message || 'Errore sconosciuto', 'danger');
            }
        } catch (err) {
            setAlert('Errore di connessione al server', 'danger');
            console.error(err);
        }
    }

    // Generic Buttons
    document.querySelectorAll('.btn-sync').forEach(btn => {
        btn.addEventListener('click', function() {
            const endpoint = this.getAttribute('data-endpoint');
            
            const originalText = this.innerHTML;
            this.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> Sincronizzazione in corso...';
            this.disabled = true;

            performSync(endpoint).then(() => {
                this.innerHTML = originalText;
                this.disabled = false;
            });
        });
    });

    // Items form
    const itemForm = document.getElementById('items-sync-form');
    itemForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const input = document.getElementById('category_search_input');
        const list = document.getElementById('categories_list');
        
        let catId = null;
        for (let i = 0; i < list.options.length; i++) {
            if (list.options[i].value === input.value) {
                catId = list.options[i].getAttribute('data-id');
                break;
            }
        }

        if(!catId) {
            alert('Seleziona una categoria valida dalla lista.');
            return;
        }

        const btn = document.getElementById('btn-sync-items');
        const originalText = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> in corso...';
        btn.disabled = true;

        performSync('items', {id_category: catId}).then(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    });

});
</script>
