/* =========================================================
   CRMS — car-details.js
   Gallery thumbnail switching on the Car Details page
   ========================================================= */
document.addEventListener('DOMContentLoaded', () => {
    const mainImg = document.getElementById('galleryMain');
    const thumbs  = document.querySelectorAll('.gallery-thumbs button');
    if (!mainImg || !thumbs.length) return;

    thumbs.forEach((thumb) => {
        thumb.addEventListener('click', () => {
            const src = thumb.getAttribute('data-full');
            mainImg.src = src;
            thumbs.forEach(t => t.classList.remove('active'));
            thumb.classList.add('active');
        });
    });
});
