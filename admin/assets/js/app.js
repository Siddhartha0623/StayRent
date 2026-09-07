function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    sidebar.classList.toggle('show');
    overlay.classList.toggle('show');
}

function showToast(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    if (!container) return;
    const icons = { success: 'fa-check-circle', error: 'fa-times-circle', warning: 'fa-exclamation-triangle', info: 'fa-info-circle' };
    const colors = { success: 'text-success', error: 'text-danger', warning: 'text-warning', info: 'text-info' };
    const id = 'toast-' + Date.now();
    const html = `
        <div id="${id}" class="toast align-items-center border-0" role="alert">
            <div class="d-flex">
                <div class="toast-body">
                    <i class="fas ${icons[type] || icons.info} ${colors[type] || colors.info} me-2"></i>${message}
                </div>
                <button type="button" class="btn-close btn-close-sm me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>`;
    container.insertAdjacentHTML('beforeend', html);
    const toastEl = document.getElementById(id);
    const toast = new bootstrap.Toast(toastEl, { delay: 4000 });
    toast.show();
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
}

function confirmAction(message, callback) {
    if (confirm(message)) callback();
}

function paginate(page, formId) {
    const form = document.getElementById(formId);
    if (form) {
        let input = form.querySelector('input[name="page"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'page';
            form.appendChild(input);
        }
        input.value = page;
        form.submit();
    }
}

function zoomImage(src) {
    let container = document.getElementById('zoomContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'zoomContainer';
        container.className = 'zoom-container';
        container.innerHTML = '<img src="" alt="Zoom">';
        container.onclick = () => container.classList.remove('show');
        document.body.appendChild(container);
    }
    container.querySelector('img').src = src;
    container.classList.add('show');
}

function escapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function generateStars(rating) {
    let html = '<span class="star-rating">';
    for (let i = 1; i <= 5; i++) {
        html += i <= rating ? '<i class="fas fa-star"></i>' : '<i class="fas fa-star empty"></i>';
    }
    html += '</span>';
    return html;
}

function initDashboardCharts() {
    fetchMonthlySignups();
    fetchPropertiesByCity();
    fetchUsersByRole();
    fetchMonthlyBookings();
}

function fetchMonthlySignups() {
    fetch('/admin/api/dashboard.php?action=monthly_signups')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const ctx = document.getElementById('signupsChart');
                if (ctx) {
                    new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: data.data.map(d => d.month),
                            datasets: [{
                                label: 'Signups',
                                data: data.data.map(d => d.count),
                                borderColor: '#4f46e5',
                                backgroundColor: 'rgba(79,70,229,.1)',
                                fill: true,
                                tension: .4,
                                pointRadius: 4,
                                pointBackgroundColor: '#4f46e5'
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { beginAtZero: true, ticks: { stepSize: 1 } },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            }
        })
        .catch(() => {});
}

function fetchPropertiesByCity() {
    fetch('/admin/api/dashboard.php?action=properties_by_city')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const ctx = document.getElementById('cityChart');
                if (ctx) {
                    new Chart(ctx, {
                        type: 'bar',
                        data: {
                            labels: data.data.map(d => d.city),
                            datasets: [{
                                label: 'Properties',
                                data: data.data.map(d => d.count),
                                backgroundColor: ['#4f46e5','#059669','#d97706','#dc2626','#7c3aed','#0891b2','#db2777'],
                                borderRadius: 6,
                                barThickness: 28
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { beginAtZero: true, ticks: { stepSize: 1 } },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            }
        })
        .catch(() => {});
}

function fetchUsersByRole() {
    fetch('/admin/api/dashboard.php?action=users_by_role')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const ctx = document.getElementById('roleChart');
                if (ctx) {
                    new Chart(ctx, {
                        type: 'doughnut',
                        data: {
                            labels: data.data.map(d => d.role),
                            datasets: [{
                                data: data.data.map(d => d.count),
                                backgroundColor: ['#4f46e5','#059669','#d97706','#dc2626'],
                                borderWidth: 2,
                                borderColor: '#fff'
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { position: 'bottom', labels: { padding: 16, usePointStyle: true } }
                            },
                            cutout: '65%'
                        }
                    });
                }
            }
        })
        .catch(() => {});
}

function fetchMonthlyBookings() {
    fetch('/admin/api/dashboard.php?action=monthly_bookings')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const ctx = document.getElementById('bookingsChart');
                if (ctx) {
                    new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: data.data.map(d => d.month),
                            datasets: [{
                                label: 'Bookings',
                                data: data.data.map(d => d.count),
                                borderColor: '#059669',
                                backgroundColor: 'rgba(5,150,105,.1)',
                                fill: true,
                                tension: .4,
                                pointRadius: 4,
                                pointBackgroundColor: '#059669'
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { beginAtZero: true, ticks: { stepSize: 1 } },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            }
        })
        .catch(() => {});
}

function loadNotifications() {
    fetch('/admin/api/notifications.php')
        .then(r => r.json())
        .then(data => {
            const badge = document.getElementById('notifBadge');
            const list = document.getElementById('notifDropdown');
            if (badge) {
                badge.textContent = data.count || 0;
                badge.style.display = (data.count > 0) ? 'block' : 'none';
            }
            if (list && data.success) {
                let rows = '';
                if (data.items && data.items.length > 0) {
                    data.items.forEach(n => {
                        const href = n.type === 'message' ? '/admin/pages/messages.php' : '/admin/pages/verifications.php';
                        rows += '<li><a class="dropdown-item small text-wrap" href="' + href + '">' +
                            escapeHtml(n.text) + '<br><span class="text-muted">' + escapeHtml(n.time) + '</span></a></li>';
                    });
                } else {
                    rows = '<li><span class="dropdown-item-text text-muted small">No notifications</span></li>';
                }
                list.innerHTML = '<li><h6 class="dropdown-header">Notifications</h6></li>' + rows;
            }
        })
        .catch(() => {});
}

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('signupsChart')) initDashboardCharts();
    loadNotifications();
    setInterval(loadNotifications, 60000);
});
