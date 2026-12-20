/* =========================================================
   CRMS — main.js
   Shared interactivity across every page
   ========================================================= */

document.addEventListener('DOMContentLoaded', () => {
    initNavToggle();
    initPasswordToggles();
    initFlashToast();
});

/* Mobile nav toggle */
function initNavToggle() {
    const toggle = document.getElementById('navToggle');
    const nav = document.getElementById('mainNav');
    if (!toggle || !nav) return;
    toggle.addEventListener('click', () => nav.classList.toggle('open'));
}

/* Password show/hide eye icons (works for any [data-toggle-password]) */
function initPasswordToggles() {
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        const targetId = btn.getAttribute('data-toggle-password');
        const input = document.getElementById(targetId);
        const label = btn.querySelector('.toggle-visibility-label');

        const updateState = () => {
            if (!input) return;
            const isVisible = input.type === 'text';
            btn.classList.toggle('is-visible', isVisible);
            btn.setAttribute('aria-label', isVisible ? 'Hide password' : 'Show password');
            btn.title = isVisible ? 'Hide password' : 'Show password';
            if (label) {
                label.textContent = isVisible ? 'Hide' : 'Show';
            }
        };

        updateState();

        btn.addEventListener('click', () => {
            if (!input) return;
            input.type = input.type === 'password' ? 'text' : 'password';
            updateState();
        });
    });
}

function fillVehicleForm(vehicle) {
    const form = document.getElementById('vehicleForm');
    if (!form || !vehicle) return;

    const title = document.getElementById('vehicle-form-title');
    if (title) {
        title.textContent = 'Edit Vehicle';
    }

    form.querySelector('[name="action"]').value = 'update';
    form.querySelector('[name="vehicle_id"]').value = vehicle.id || '';

    const fieldMap = {
        brand: vehicle.brand || '',
        model: vehicle.model || '',
        vehicle_type: vehicle.vehicle_type || 'Sedan',
        year: vehicle.year || '',
        plate_number: vehicle.plate_number || '',
        price_per_day: vehicle.price_per_day || '',
        mileage: vehicle.mileage || '0',
        fuel_type: vehicle.fuel_type || 'Petrol',
        transmission: vehicle.transmission || 'Automatic',
        vehicle_condition: vehicle.vehicle_condition || 'Excellent',
        location: vehicle.location || 'Dodoma',
        description: vehicle.description || '',
        cover_image: vehicle.cover_image || 'car-placeholder.jpg',
        status: vehicle.status || 'Available'
    };

    Object.entries(fieldMap).forEach(([name, value]) => {
        const field = form.elements.namedItem(name);
        if (field) {
            field.value = value;
        }
    });

    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

/* Reusable toast notification */
function showToast(message, timeout = 15000) {
    let toast = document.querySelector('.toast');
    if (!toast) {
        toast = document.createElement('div');
        toast.className = 'toast';
        document.body.appendChild(toast);
    }
    toast.textContent = message;
    requestAnimationFrame(() => toast.classList.add('show'));
    clearTimeout(toast._hideTimer);
    toast._hideTimer = setTimeout(() => toast.classList.remove('show'), timeout);
}

/* Auto-show a toast if the server flashed a message via data attribute on <body> */
function initFlashToast() {
    const body = document.body;
    const msg = body.getAttribute('data-flash-success') || body.getAttribute('data-flash-error');
    if (msg) showToast(msg);
}

/* Simple client-side form validation helper used by auth pages */
function validateRequiredFields(form) {
    let valid = true;
    form.querySelectorAll('[required]').forEach((field) => {
        const wrapper = field.closest('.field-group') || field.parentElement;
        if (!field.value.trim()) {
            valid = false;
            wrapper.style.setProperty('--border-soft', 'red');
            field.style.borderColor = 'var(--red)';
        } else {
            field.style.borderColor = '';
        }
    });
    return valid;
}
