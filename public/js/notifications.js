document.addEventListener('DOMContentLoaded', function() {
    if (!window.VAPID_PUBLIC_KEY) return;

    // 1. Service Worker & Push
    if ('serviceWorker' in navigator && 'PushManager' in window) {
        navigator.serviceWorker.register('/sw.js', { scope: '/' })
        .then(function(registration) {
            console.log('Service Worker registered');
            initializePush(registration);
        })
        .catch(function(error) {
            console.error('Service Worker Error', error);
        });
    }

    // 2. UI: Load Notifications
    loadNotifications();

    // 3. UI: Poll for notifications every 60s
    setInterval(loadNotifications, 60000);

    // 4. UI: Mark all read
    const markAllBtn = document.getElementById('markAllReadBtn');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', function(e) {
            e.stopPropagation(); // Avoid closing dropdown
            
            fetch('/api/notifications/mark-all-read', {
        method: 'POST',
        headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' }})
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    loadNotifications();
                }
            });
        });
    }

    // 5. UI: Dropdown open -> maybe refresh?
    const dropdownBtn = document.getElementById('notificationDropdownBtn');
    if (dropdownBtn) {
        dropdownBtn.addEventListener('show.bs.dropdown', function () {
           loadNotifications();
        });
    }
});

function initializePush(registration) {
    registration.pushManager.getSubscription()
    .then(function(subscription) {
        if (subscription) {
            // Validate the existing subscription against the current VAPID key.
            // If the applicationServerKey doesn't match (e.g. VAPID rotated, or
            // a stale subscription migrated from another domain), unsubscribe
            // the old one and re-subscribe with the correct key.
            var currentKey = window.VAPID_PUBLIC_KEY;
            var subKeyRaw = subscription.options && subscription.options.applicationServerKey;
            var subKeyB64 = subKeyRaw ? uint8ArrayToB64(new Uint8Array(subKeyRaw)) : null;
            var keyMatches = subKeyB64 && currentKey &&
                subKeyB64.replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '') ===
                currentKey.replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

            if (keyMatches) {
                // Keys match — re-save (refresh user_id mapping if user changed)
                updateSubscriptionOnServer(subscription);
            } else {
                console.log("Subscription VAPID key mismatch — unsubscribing and re-subscribing.");
                subscription.unsubscribe().then(function() {
                    subscribeUser(registration);
                }).catch(function() {
                    // If unsubscribe fails, try subscribing anyway
                    subscribeUser(registration);
                });
            }
        } else {
            console.log("No subscription found. Permission state:", Notification.permission);
            if (Notification.permission === 'granted') {
                 // Try to auto subscribe
                 subscribeUser(registration);
            } else if (Notification.permission === 'default') {
                 // Show button
                 addSubscribeButton(registration);
            } else {
                 // Notifications blocked — show a hint so the user knows
                 // they need to unblock in browser settings.
                 console.log("Notifications blocked.");
                 addBlockedHint();
            }
        }
    });
}

// Helper: Uint8Array → base64url string (for VAPID key comparison)
function uint8ArrayToB64(arr) {
    var chars = [];
    for (var i = 0; i < arr.length; i++) {
        chars.push(String.fromCharCode(arr[i]));
    }
    return btoa(chars.join(''));
}

function addSubscribeButton(registration) {
    const header = document.querySelector('.notification-header');
    if (header && !document.getElementById('enablePushBtn')) {
        const btn = document.createElement('button');
        btn.id = 'enablePushBtn';
        btn.className = 'btn btn-sm btn-outline-primary ms-2 p-1';
        btn.style.fontSize = '0.7rem';
        btn.textContent = 'Attiva Push';
        btn.type = 'button';
        
        btn.addEventListener('click', function(e) {
            e.stopPropagation(); // Avoid closing dropdown
            
            if (Notification.permission === 'default') {
                Notification.requestPermission().then(function(permission) {
                    if (permission === 'granted') {
                        subscribeUser(registration);
                    }
                });
            } else if (Notification.permission === 'granted') {
                 subscribeUser(registration);
            } else {
                alert('Hai bloccato le notifiche. Sbloccale dalle impostazioni del browser.');
            }
        });
        
        header.appendChild(btn);
    }
}

function addBlockedHint() {
    const header = document.querySelector('.notification-header');
    if (header && !document.getElementById('pushBlockedHint')) {
        const span = document.createElement('span');
        span.id = 'pushBlockedHint';
        span.className = 'text-muted small ms-2';
        span.style.fontSize = '0.65rem';
        span.textContent = '🔒 ' + (document.documentElement.lang === 'it'
            ? 'Notifiche bloccate — sbloccale nelle impostazioni del browser'
            : 'Notifications blocked — unblock in browser settings');
        header.appendChild(span);
    }
}

function subscribeUser(registration) {
    // If VAPID key is missing or invalid, conversion fails
    let applicationServerKey;
    try {
        applicationServerKey = urlB64ToUint8Array(window.VAPID_PUBLIC_KEY);
    } catch (e) {
        console.error("Invalid VAPID Key", e);
        return;
    }

    registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: applicationServerKey.buffer
    })
    .then(function(subscription) {
        console.log('User subscribed:', subscription);
        updateSubscriptionOnServer(subscription);
        const btn = document.getElementById('enablePushBtn');
        if(btn) btn.remove();
    })
    .catch(function(err) {
        console.log('Failed to subscribe the user: ', err);
        // Show the button so the user can retry manually
        addSubscribeButton(registration);
    });
}

function updateSubscriptionOnServer(subscription) {
    const key = subscription.getKey('p256dh');
    const token = subscription.getKey('auth');
    
    fetch('/api/notifications/subscribe', {
        method: 'POST',
        headers: {
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            endpoint: subscription.endpoint,
            keys: {
                p256dh: key ? btoa(String.fromCharCode.apply(null, new Uint8Array(key))) : '',
                auth: token ? btoa(String.fromCharCode.apply(null, new Uint8Array(token))) : ''
            }
        })
    });
}

function urlB64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64 = (base64String + padding)
        .replace(/\-/g, '+')
        .replace(/_/g, '/');

    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);

    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

function loadNotifications() {
    fetch('/api/notifications')
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            renderNotifications(data.notifications);
        }
    })
    .catch(err => console.error(err));
}

function renderNotifications(notifications) {
    const list = document.querySelector('.notification-list');
    const badge = document.querySelector('.notification-badge');
    const bell = document.querySelector('#notificationDropdownBtn');
    
    if (!list || !bell) return;

    // 1. Update Badge
    if (notifications.length > 0) {
        // Mostra badge se ci sono notifiche
        badge.innerText = notifications.length;
        badge.style.removeProperty('display'); // Remove inline display:none
        badge.classList.remove('d-none'); // Remove Bootstrap d-none if present
    } else {
        // Nascondi badge se 0
        badge.innerText = '0';
        badge.style.display = 'none';
        badge.classList.add('d-none');
    }

    // 2. Render List
    list.innerHTML = '';
    if (notifications.length === 0) {
        list.innerHTML = '<li class="dropdown-item text-muted text-center small py-3">Nessuna notifica</li>';
        return;
    }

    notifications.forEach(notif => {
        const item = document.createElement('li');
        item.style.minWidth = "300px";
        item.style.whiteSpace = "normal";
        
        // Use a div inside LI for layout, actual link separated from action button
        // to avoid event propagation hell
        
        const content = document.createElement('div');
        content.className = "dropdown-item border-bottom py-2";
        content.innerHTML = `
            <div class="d-flex w-100 justify-content-between align-items-center mb-1">
                <small class="text-muted" style="font-size:0.75rem">
                    ${new Date(notif.created_at).toLocaleDateString()} ${new Date(notif.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}
                </small>
                <div class="mark-read-btn-wrapper" style="cursor:pointer; padding:0 5px;" title="Segna come letto">
                     <i class="bi bi-check-lg text-primary" style="font-size:1.1rem"></i>
                </div>
            </div>
            <a href="${notif.link || '#'}" class="text-decoration-none text-body notif-link d-block">
                <p class="mb-0 small text-wrap">${notif.message}</p>
            </a>
        `;
        
        // Handle Mark Read Click
        const btnWrapper = content.querySelector('.mark-read-btn-wrapper');
        btnWrapper.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation(); // Stop dropdown close
            markAsRead(notif.id);
        });

        // Handle Link Click (Mark read + navigate)
        const link = content.querySelector('.notif-link');
        link.addEventListener('click', (e) => {
             // Navigation will happen naturally. We just fire the API call without waiting.
             markAsRead(notif.id);
        });

        item.appendChild(content);
        list.appendChild(item);
    });
}

function markAsRead(id) {
    if (!id) return;
    
    // Optimistic UI Update: remove immediately
    
    fetch('/api/notifications/mark-read', {
        method: 'POST',
        headers: {
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'Content-Type': 'application/json' },
        body: JSON.stringify({ notification_id: id })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            loadNotifications();
        }
    })
    .catch(err => console.error(err));
}
