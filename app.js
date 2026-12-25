// Konfirmasi sebelum menjalankan aksi
document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
        const message = el.dataset.confirm;

        if (!confirm(message)) {
            e.preventDefault();
        }
    });
});

// Perbarui tampilan harga berdasarkan durasi
document.querySelectorAll('[data-duration]').forEach((el) => {
    el.addEventListener('change', () => {
        const output = document.querySelector(el.dataset.duration);
        const selectedOption = el.selectedOptions[0];

        if (output) {
            output.textContent = selectedOption.dataset.price || '';
        }
    });
});