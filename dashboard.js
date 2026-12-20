/* =========================================================
   CRMS — dashboard.js
   Small interactivity for the Car Owner Dashboard:
   highlights active sidebar link, confirms destructive actions.
   ========================================================= */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (e) => {
            const msg = el.getAttribute('data-confirm') || 'Are you sure?';
            if (!confirm(msg)) e.preventDefault();
        });
    });

    const body = document.body;
    const dashShell = document.querySelector('.dash-shell');
    const mobileSidebarToggle = document.getElementById('dashboardMobileToggle');
    const mobileSidebarBackdrop = document.getElementById('dashboardSidebarBackdrop');
    const themeToggle = document.getElementById('dashboardThemeToggle');
    const savedTheme = localStorage.getItem('crms-dashboard-theme');
    const isCompactViewport = () => window.matchMedia('(max-width: 1024px)').matches;

    if (dashShell && mobileSidebarToggle && mobileSidebarBackdrop) {
        const setMobileSidebarState = (open) => {
            dashShell.classList.toggle('mobile-sidebar-open', open);
            mobileSidebarBackdrop.classList.toggle('is-visible', open);
            mobileSidebarToggle.setAttribute('aria-expanded', String(open));
            mobileSidebarToggle.setAttribute('aria-label', open ? 'Close dashboard navigation' : 'Open dashboard navigation');
        };

        setMobileSidebarState(false);

        mobileSidebarToggle.addEventListener('click', () => {
            setMobileSidebarState(!dashShell.classList.contains('mobile-sidebar-open'));
        });

        mobileSidebarBackdrop.addEventListener('click', () => setMobileSidebarState(false));

        dashShell.querySelectorAll('.dash-sidebar a').forEach((link) => {
            link.addEventListener('click', () => setMobileSidebarState(false));
        });

        window.addEventListener('resize', () => {
            if (!isCompactViewport()) setMobileSidebarState(false);
        });
    }

    if (savedTheme === 'light') {
        body.classList.add('dashboard-light');
    }

    if (themeToggle) {
        const updateThemeLabel = () => {
            const isLight = body.classList.contains('dashboard-light');
            themeToggle.textContent = isLight ? 'Switch to Dark Theme' : 'Switch to Light Theme';
            themeToggle.setAttribute('aria-label', isLight ? 'Switch to dark theme' : 'Switch to light theme');
            themeToggle.title = isLight ? 'Switch to dark theme' : 'Switch to light theme';
        };

        updateThemeLabel();

        themeToggle.addEventListener('click', () => {
            body.classList.toggle('dashboard-light');
            const isLight = body.classList.contains('dashboard-light');
            localStorage.setItem('crms-dashboard-theme', isLight ? 'light' : 'dark');
            updateThemeLabel();
        });
    }

    const navLinks = document.querySelectorAll('.dash-sidebar .nav-link');
    navLinks.forEach((link) => {
        link.addEventListener('click', (event) => {
            const href = link.getAttribute('href');
            if (href && href.startsWith('#')) {
                event.preventDefault();
                const target = document.getElementById(href.slice(1));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }

            navLinks.forEach((item) => item.classList.toggle('active', item === link));
        });
    });

    const paymentMethodsList = document.getElementById('payment-methods-list');
    if (paymentMethodsList) {
        const methodOptions = ['M-Pesa', 'Airtel Money', 'Bank Transfer', 'Cash'];
        const reindexPaymentMethods = () => {
            const rows = Array.from(paymentMethodsList.querySelectorAll('.payment-method-row'));
            rows.forEach((row, index) => {
                row.querySelectorAll('[name]').forEach((field) => {
                    const originalName = field.getAttribute('name') || '';
                    if (!originalName.includes('payment_methods[')) return;
                    field.name = originalName.replace(/payment_methods\[\d+\]/, `payment_methods[${index}]`);
                });
            });
        };

        const createPaymentMethodRow = (index) => {
            const row = document.createElement('div');
            row.className = 'payment-method-row';
            row.innerHTML = `
                <div class="field-group" style="margin:0;">
                    <label>Method</label>
                    <select name="payment_methods[${index}][method_name]" required>
                        <option value="">Select method</option>
                        ${methodOptions.map((method) => `<option value="${method}">${method}</option>`).join('')}
                    </select>
                </div>
                <div class="field-group" style="margin:0;">
                    <label>Account / Number</label>
                    <input type="text" name="payment_methods[${index}][account_details]" placeholder="0712XXXXXX or account name" required>
                </div>
                <label class="payment-method-primary">
                    <input type="checkbox" name="payment_methods[${index}][is_primary]" value="1">
                    Primary
                </label>
                <button type="button" class="btn btn-outline btn-sm remove-payment-method" aria-label="Remove this payment method">Remove</button>
            `;
            return row;
        };

        document.getElementById('add-payment-method')?.addEventListener('click', () => {
            const nextIndex = paymentMethodsList.querySelectorAll('.payment-method-row').length;
            paymentMethodsList.appendChild(createPaymentMethodRow(nextIndex));
        });

        paymentMethodsList.addEventListener('click', (event) => {
            const removeButton = event.target.closest('.remove-payment-method');
            if (!removeButton) return;
            const row = removeButton.closest('.payment-method-row');
            if (!row) return;
            const rows = paymentMethodsList.querySelectorAll('.payment-method-row');
            if (rows.length <= 1) {
                row.querySelectorAll('input, select').forEach((field) => {
                    if (field.tagName === 'SELECT') {
                        field.selectedIndex = 0;
                    } else {
                        field.value = '';
                        if (field.type === 'checkbox') field.checked = false;
                    }
                });
                return;
            }
            row.remove();
            reindexPaymentMethods();
        });

        paymentMethodsList.addEventListener('change', (event) => {
            if (!(event.target instanceof HTMLInputElement) || event.target.type !== 'checkbox' || !event.target.name.includes('[is_primary]')) {
                return;
            }

            const rows = paymentMethodsList.querySelectorAll('.payment-method-row');
            rows.forEach((row) => {
                const checkbox = row.querySelector('input[type="checkbox"][name$="[is_primary]"]');
                if (checkbox && checkbox !== event.target) {
                    checkbox.checked = false;
                }
            });
            event.target.checked = true;
        });
    }

    const searchInput = document.getElementById('dashboardSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', (event) => {
            const query = event.target.value.trim().toLowerCase();
            const tables = document.querySelectorAll('.data-table tbody');

            tables.forEach((tableBody) => {
                const rows = tableBody.querySelectorAll('tr');
                let visibleRows = 0;

                rows.forEach((row) => {
                    const match = !query || row.textContent.toLowerCase().includes(query);
                    row.style.display = match ? '' : 'none';
                    if (match) visibleRows += 1;
                });

                if (visibleRows === 0 && query) {
                    const emptyRow = document.createElement('tr');
                    emptyRow.className = 'search-empty-row';
                    emptyRow.innerHTML = '<td colspan="100%" class="muted">No matching results found.</td>';
                    tableBody.appendChild(emptyRow);
                } else {
                    const emptyRow = tableBody.querySelector('.search-empty-row');
                    if (emptyRow) emptyRow.remove();
                }
            });
        });
    }

    // "View all" quick expanders for recent bookings / payments tables
    document.querySelectorAll('[data-toggle-rows]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const table = document.querySelector(btn.getAttribute('data-toggle-rows'));
            if (!table) return;
            table.querySelectorAll('tr.extra-row').forEach((row) => {
                row.style.display = row.style.display === 'table-row' ? 'none' : 'table-row';
            });
            btn.textContent = btn.textContent.trim() === 'View All' ? 'View Less' : 'View All';
        });
    });
});
