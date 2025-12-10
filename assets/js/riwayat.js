// ========================================================
//  RIWAYAT PEMINJAMAN - AJAX FILTER + PAGINATION
// ========================================================

document.addEventListener("DOMContentLoaded", () => {

    // FIRST LOAD
    loadRiwayat(1);

    // ========================================================
    //  EVENT LISTENER FILTER (AUTO AJAX)
    // ========================================================
    document.querySelector("[name='search']").addEventListener("input", () => loadRiwayat(1));
    document.querySelector("[name='status']").addEventListener("change", () => loadRiwayat(1));
    document.querySelector("[name='start_date']").addEventListener("change", () => loadRiwayat(1));
    document.querySelector("[name='end_date']").addEventListener("change", () => loadRiwayat(1));

    // ========================================================
    //  FUNGSI LOAD DATA VIA AJAX
    // ========================================================
    function loadRiwayat(page = 1) {

        const formData = new FormData();
        formData.append("search", document.querySelector("[name='search']").value);
        formData.append("status", document.querySelector("[name='status']").value);
        formData.append("start_date", document.querySelector("[name='start_date']").value);
        formData.append("end_date", document.querySelector("[name='end_date']").value);
        formData.append("page", page);

        // TAMPILKAN SKELETON
        document.getElementById("skeleton-loader").style.display = "block";
        document.getElementById("result-container").innerHTML = "";

fetch("ajax_riwayat_peminjaman.php", {
    method: "POST",
    body: formData
})
.then(res => res.text())
.then(html => {

    document.getElementById("skeleton-loader").style.display = "none";
    document.getElementById("result-container").innerHTML = html;

    document.querySelectorAll(".ajax-page").forEach(btn => {
        btn.addEventListener("click", function () {
            loadRiwayat(this.dataset.page);
        });
    });

})
.catch(err => {
    console.error("AJAX Error:", err);

    document.getElementById("skeleton-loader").style.display = "none";
    document.getElementById("result-container").innerHTML =
        "<p style='color:red;text-align:center;'>Gagal memuat data.</p>";
});

    }

});
