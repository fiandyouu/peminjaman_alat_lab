document.addEventListener("DOMContentLoaded", () => {

    const alatContainer = document.getElementById("alat-container");
    const searchInput = document.getElementById("searchInput");
    const kategoriFilter = document.getElementById("kategoriFilter");

    loadAlat();

    function showSkeleton() {
        alatContainer.innerHTML = "";
        for (let i = 0; i < 8; i++) {
            alatContainer.innerHTML += `
                <div class="col-md-4 col-lg-3">
                    <div class="card skeleton" style="height:260px; border-radius:12px;"></div>
                </div>`;
        }
    }

    function loadAlat() {
        showSkeleton();

        const form = new FormData();
        form.append("search", searchInput.value);
        form.append("kategori", kategoriFilter.value);

fetch("ajax_dashboard_alat.php", {
    method: "POST",
    body: form
})
.then(res => res.text())
.then(html => {
    alatContainer.innerHTML = html;
})
.catch(err => {
    console.error("AJAX Error:", err);
    alatContainer.innerHTML =
        "<p style='color:red;text-align:center;'>Gagal memuat data.</p>";
});

    }

    searchInput.addEventListener("input", () => loadAlat());
    kategoriFilter.addEventListener("change", () => loadAlat());
});
