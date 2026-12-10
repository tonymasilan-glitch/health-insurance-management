/**
 * CareShield HIMS - Frontend Interactivity & Offline-Safe Chart Renderer
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Mobile Sidebar Toggle
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('appSidebar');
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('open');
        });
        document.addEventListener('click', (e) => {
            if (window.innerWidth < 992 && sidebar.classList.contains('open')) {
                if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
                    sidebar.classList.remove('open');
                }
            }
        });
    }

    // 2. Limit Plan Comparison Checkboxes to Max 3
    const compareChecks = document.querySelectorAll('.compare-plan-checkbox');
    if (compareChecks.length > 0) {
        const updateLimit = () => {
            const checked = document.querySelectorAll('.compare-plan-checkbox:checked');
            compareChecks.forEach(cb => {
                if (!cb.checked) {
                    cb.disabled = checked.length >= 3;
                }
            });
        };
        compareChecks.forEach(cb => cb.addEventListener('change', updateLimit));
        updateLimit();
    }

    // 3. Auto-dismiss non-danger flash alerts after 6 seconds
    document.querySelectorAll('.alert-success, .alert-info').forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity 0.4s ease';
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 400);
        }, 6000);
    });
});

/**
 * Render Chart using Chart.js if loaded, or clean Canvas fallback when offline.
 */
window.renderAppChart = function (canvasId, type, labels, data, datasetLabel, colors) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    const palette = colors || ['#0d6efd', '#0ca678', '#f59e0b', '#dc3545', '#6366f1', '#0ea5e9'];

    if (typeof window.Chart !== 'undefined') {
        new window.Chart(canvas.getContext('2d'), {
            type: type,
            data: {
                labels: labels,
                datasets: [{
                    label: datasetLabel,
                    data: data,
                    backgroundColor: type === 'line' ? 'rgba(13, 110, 253, 0.15)' : palette,
                    borderColor: type === 'line' ? '#0d6efd' : '#ffffff',
                    borderWidth: 2,
                    fill: type === 'line',
                    tension: 0.35,
                    borderRadius: type === 'bar' ? 6 : 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: type === 'doughnut' || type === 'pie',
                        position: 'bottom'
                    }
                },
                scales: (type === 'bar' || type === 'line') ? {
                    y: { beginAtZero: true, ticks: { precision: 0 } }
                } : {}
            }
        });
        return;
    }

    // Offline Native Canvas Fallback
    const ctx = canvas.getContext('2d');
    const w = canvas.width = canvas.parentElement.clientWidth || 400;
    const h = canvas.height = 240;
    ctx.clearRect(0, 0, w, h);
    ctx.font = '12px sans-serif';

    const maxVal = Math.max(...data.map(Number), 1);
    const pad = 36;
    const chartW = w - pad * 2;
    const chartH = h - pad * 2;
    const barW = Math.max(18, (chartW / Math.max(labels.length, 1)) * 0.55);
    const step = chartW / Math.max(labels.length, 1);

    ctx.strokeStyle = '#cbd5e1';
    ctx.beginPath();
    ctx.moveTo(pad, pad);
    ctx.lineTo(pad, h - pad);
    ctx.lineTo(w - pad, h - pad);
    ctx.stroke();

    labels.forEach((lbl, i) => {
        const val = Number(data[i]) || 0;
        const barH = (val / maxVal) * (chartH - 12);
        const x = pad + i * step + (step - barW) / 2;
        const y = h - pad - barH;
        ctx.fillStyle = palette[i % palette.length];
        ctx.fillRect(x, y, barW, barH);
        ctx.fillStyle = '#334155';
        ctx.textAlign = 'center';
        ctx.fillText(String(val), x + barW / 2, y - 5);
        ctx.fillText(String(lbl).slice(0, 10), x + barW / 2, h - 14);
    });
};
