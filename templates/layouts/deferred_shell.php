<div id="deferred-loader" class="text-center py-5">
    <div class="spinner-grow text-primary" role="status" style="width: 3rem; height: 3rem;">
        <span class="visually-hidden"><?= trans('general.loading') ?></span>
    </div>
    <p class="mt-3 text-muted"><?= trans('general.loading') ?></p>
</div>

<div id="deferred-content" style="display: none;"></div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const loader = document.getElementById('deferred-loader');
    const contentContainer = document.getElementById('deferred-content');
    
    // Fetch content from the same URL with AJAX header
    fetch(window.location.href, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        if (!response.ok) throw new Error('Network error: ' + response.status);
        return response.text();
    })
    .then(html => {
        // Inject HTML
        contentContainer.innerHTML = html;
        
        // Hide loader, show content
        loader.remove();
        contentContainer.style.display = 'block';
        
        // Execute Scripts found in the response (innerHTML doesn't exec scripts by default)
        const scripts = contentContainer.querySelectorAll('script');
        scripts.forEach(oldScript => {
            const newScript = document.createElement('script');
            Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
            newScript.appendChild(document.createTextNode(oldScript.innerHTML));
            oldScript.parentNode.replaceChild(newScript, oldScript);
        });

        // Re-init Bootstrap tooltips/popovers if needed (Optional)
    })
    .catch(error => {
        logger.error(error);
        loader.innerHTML = `
            <div class="alert alert-danger">
                <?= trans('general.error') ?>: ${error.message}
            </div>
        `;
    });
});
</script>