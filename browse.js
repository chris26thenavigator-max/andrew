/* =========================================================
   CRMS — browse.js
   Client-side filtering for the Browse / Search Vehicles page.
   Vehicles are rendered server-side (PHP) with data-* attributes;
   this script filters the already-rendered cards instantly,
   then the "Apply Filters" button also re-submits the form so
   the server-side query stays in sync (works with JS disabled too).
   ========================================================= */
document.addEventListener('DOMContentLoaded', () => {
    const grid        = document.getElementById('carsGrid');
    const searchInput = document.getElementById('liveSearch');
    const typeChecks  = document.querySelectorAll('.filter-type');
    const minPrice    = document.getElementById('minPrice');
    const maxPrice    = document.getElementById('maxPrice');
    const onlyAvail   = document.getElementById('onlyAvailable');
    const emptyState  = document.getElementById('noResults');
    const resultCount = document.getElementById('resultCount');

    if (!grid) return;
    const cards = Array.from(grid.querySelectorAll('.car-card'));

    function applyFilters() {
        const term = (searchInput?.value || '').toLowerCase().trim();
        const checkedTypes = Array.from(typeChecks).filter(c => c.checked).map(c => c.value);
        const min = parseFloat(minPrice?.value) || 0;
        const max = parseFloat(maxPrice?.value) || Infinity;
        const availOnly = onlyAvail?.checked;

        let visibleCount = 0;

        cards.forEach((card) => {
            const name   = card.dataset.name.toLowerCase();
            const type   = card.dataset.type;
            const price  = parseFloat(card.dataset.price);
            const status = card.dataset.status;

            const matchesTerm = !term || name.includes(term);
            const matchesType = checkedTypes.length === 0 || checkedTypes.includes(type);
            const matchesPrice = price >= min && price <= max;
            const matchesAvail = !availOnly || status === 'Available';

            const show = matchesTerm && matchesType && matchesPrice && matchesAvail;
            card.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        if (resultCount) resultCount.textContent = `Showing ${visibleCount} vehicle${visibleCount === 1 ? '' : 's'}`;
        if (emptyState) emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
    }

    searchInput?.addEventListener('input', applyFilters);
    typeChecks.forEach(c => c.addEventListener('change', applyFilters));
    minPrice?.addEventListener('input', applyFilters);
    maxPrice?.addEventListener('input', applyFilters);
    onlyAvail?.addEventListener('change', applyFilters);

    document.getElementById('resetFilters')?.addEventListener('click', () => {
        window.location.href = 'browse-cars.php';
    });

    applyFilters();
});
