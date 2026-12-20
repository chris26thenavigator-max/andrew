/* =========================================================
   CRMS — booking.js
   Multi-step checkout: Vehicle & Dates -> Personal Details -> Confirm
   Also live-calculates rental days & total cost as dates change.
   ========================================================= */
document.addEventListener('DOMContentLoaded', () => {
    const pricePerDay = parseFloat(document.getElementById('bookingForm')?.dataset.price || 0);
    const pickupInput = document.getElementById('pickupDate');
    const returnInput = document.getElementById('returnDate');
    const daysOut      = document.getElementById('rentalDaysOut');
    const totalOut     = document.getElementById('totalCostOut');
    const totalHidden  = document.getElementById('totalCostHidden');
    const daysHidden   = document.getElementById('rentalDaysHidden');

    function formatTZS(n) {
        return 'TZS ' + Number(n).toLocaleString('en-US');
    }

    function recalc() {
        if (!pickupInput || !returnInput) return;
        const p = new Date(pickupInput.value);
        const r = new Date(returnInput.value);
        let days = Math.round((r - p) / (1000 * 60 * 60 * 24));
        if (isNaN(days) || days < 1) days = 1;

        const total = days * pricePerDay;
        if (daysOut) daysOut.textContent = `${days} day${days === 1 ? '' : 's'}`;
        if (totalOut) totalOut.textContent = formatTZS(total);
        if (totalHidden) totalHidden.value = total;
        if (daysHidden) daysHidden.value = days;
    }

    pickupInput?.addEventListener('change', recalc);
    returnInput?.addEventListener('change', recalc);
    recalc();

    const paymentMethodSelect = document.getElementById('payment_method');
    const ownerPaymentDisplay = document.getElementById('owner_payment_account_display');
    if (paymentMethodSelect && ownerPaymentDisplay) {
        const syncOwnerAccountDisplay = () => {
            const selectedOption = paymentMethodSelect.selectedOptions[0];
            const account = selectedOption?.dataset.account || '';
            ownerPaymentDisplay.value = account || 'Owner has not added a payment account yet.';
        };
        paymentMethodSelect.addEventListener('change', syncOwnerAccountDisplay);
        syncOwnerAccountDisplay();
    }

    /* ---- Demo payment modal ---- */
    const demoPaymentModal = document.getElementById('demoPaymentModal');
    const demoPaymentTrigger = document.getElementById('demoPaymentTrigger');
    const demoPaymentSubmit = document.getElementById('demoPaymentSubmit');
    const demoPaymentPin = document.getElementById('demoPaymentPin');
    const bookingForm = document.getElementById('bookingForm');

    function openDemoPaymentModal() {
        if (!demoPaymentModal || !demoPaymentPin) return;
        demoPaymentModal.classList.add('is-open');
        demoPaymentModal.setAttribute('aria-hidden', 'false');
        setTimeout(() => demoPaymentPin.focus(), 50);
    }

    function closeDemoPaymentModal() {
        if (!demoPaymentModal || !demoPaymentPin) return;
        demoPaymentModal.classList.remove('is-open');
        demoPaymentModal.setAttribute('aria-hidden', 'true');
        demoPaymentPin.value = '';
    }

    demoPaymentTrigger?.addEventListener('click', openDemoPaymentModal);
    demoPaymentSubmit?.addEventListener('click', () => {
        if (!bookingForm || !demoPaymentPin) return;
        const pin = demoPaymentPin.value.trim();
        if (!/^\d{4}$/.test(pin)) {
            demoPaymentPin.style.borderColor = 'var(--red)';
            showToast('Please enter a valid 4-digit demo PIN');
            demoPaymentPin.focus();
            return;
        }

        demoPaymentPin.style.borderColor = '';
        showToast('Payment authorized. Generating receipt...');
        bookingForm.submit();
    });

    document.querySelectorAll('[data-close-demo-payment]').forEach((el) => {
        el.addEventListener('click', closeDemoPaymentModal);
    });

    demoPaymentPin?.addEventListener('input', () => {
        demoPaymentPin.style.borderColor = '';
    });

    /* ---- Step navigation ---- */
    const steps = Array.from(document.querySelectorAll('.checkout-step'));
    const stepIndicators = Array.from(document.querySelectorAll('.progress-steps .p-step'));
    const bookingBackButton = document.getElementById('bookingBackButton');
    let current = 0;

    function showStep(index) {
        steps.forEach((s, i) => s.style.display = i === index ? 'block' : 'none');
        stepIndicators.forEach((s, i) => {
            s.classList.toggle('active', i === index);
            s.classList.toggle('done', i < index);
        });
        window.scrollTo({ top: document.querySelector('.checkout-shell')?.offsetTop - 90 || 0, behavior: 'smooth' });
    }

    document.querySelectorAll('[data-next-step]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const activeStep = steps[current];
            const requiredFields = activeStep.querySelectorAll('[required]');
            let ok = true;
            requiredFields.forEach((f) => {
                if (!f.value.trim()) { ok = false; f.style.borderColor = 'var(--red)'; }
                else f.style.borderColor = '';
            });

            if (current === steps.length - 1) {
                const paymentMethod = document.getElementById('payment_method');
                if (paymentMethod && !paymentMethod.value) {
                    ok = false;
                    paymentMethod.style.borderColor = 'var(--red)';
                }
            }
            if (!ok) { showToast('Please fill in all required fields'); return; }
            if (current < steps.length - 1) { current++; showStep(current); }
        });
    });

    document.querySelectorAll('[data-prev-step]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (current > 0) { current--; showStep(current); }
        });
    });

    bookingBackButton?.addEventListener('click', () => {
        if (current > 0) {
            current--;
            showStep(current);
            return;
        }

        window.location.href = 'browse-cars.php';
    });

    if (steps.length) showStep(current);
});
