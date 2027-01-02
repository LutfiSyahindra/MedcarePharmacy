<dialog id="medicinePurchaseHistory" class="medicine-purchase-history" aria-labelledby="medicinePurchaseHistoryTitle" aria-describedby="medicinePurchaseHistoryHint">
    <header class="medicine-history-header">
        <div>
            <span class="medicine-history-eyebrow"><i class="mdi mdi-history" aria-hidden="true"></i> Riwayat pembelian obat</span>
            <h5 id="medicinePurchaseHistoryTitle">Semua Obat yang Pernah Dibeli</h5>
            <span id="medicinePurchaseHistoryCode" class="medicine-history-code"></span>
        </div>
        <button type="button" class="btn-close medicine-history-close" aria-label="Tutup riwayat pembelian" autofocus></button>
    </header>
    <div class="medicine-history-tools">
        <form id="medicineHistorySearchForm" role="search">
            <div class="medicine-history-search-controls">
                <div class="medicine-history-filter">
                    <label for="medicineHistoryDistributor">Distributor</label>
                    <select id="medicineHistoryDistributor" class="form-select" aria-controls="medicineHistoryList">
                        <option value=""></option>
                    </select>
                </div>
                <div class="medicine-history-filter">
                    <label for="medicineHistorySearch">Obat</label>
                    <select id="medicineHistorySearch" class="form-select" aria-controls="medicineHistoryList">
                        <option value=""></option>
                    </select>
                </div>
                <button type="button" id="resetMedicineHistorySearch" class="btn btn-outline-secondary" disabled>Reset</button>
            </div>
        </form>
        <button type="button" id="showAllMedicineHistory" class="btn btn-link d-none">Tampilkan semua obat</button>
    </div>
    <div class="medicine-history-body">
        <p id="medicinePurchaseHistoryHint" class="medicine-history-hint">Centang obat dari satu distributor untuk membuat PO. Pilihan tetap tersimpan saat mencari atau berpindah halaman. Harga dan diskon mengikuti riwayat yang dipilih; jumlah dan satuan dapat diubah pada formulir PO. Harga setelah diskon belum termasuk PPN dan biaya lain.</p>
        <div id="medicineHistoryStatus" class="medicine-history-status" role="status" aria-live="polite"></div>
        <button type="button" id="retryMedicineHistory" class="btn btn-outline-primary d-none">Coba lagi</button>
        <div id="medicineHistoryList" class="medicine-history-list" aria-busy="false"></div>
    </div>
    <div class="medicine-history-order-tools">
        <div class="medicine-history-order-summary">
            <span id="medicineHistorySelectedCount" role="status" aria-live="polite">Belum ada obat dipilih</span>
            <span id="medicineHistoryOrderError" class="text-danger" role="alert"></span>
        </div>
        <button type="button" id="clearMedicineHistorySelection" class="btn btn-outline-secondary" disabled>Hapus pilihan</button>
        <button type="button" id="createPurchaseOrderFromHistory" class="btn btn-primary" disabled>
            <i class="mdi mdi-cart-plus" aria-hidden="true"></i> <span id="medicineHistoryOrderAction">Buat PO</span>
        </button>
    </div>
    <footer class="medicine-history-footer">
        <span id="medicineHistoryCount" role="status" aria-live="polite"></span>
        <nav id="medicineHistoryPagination" class="medicine-history-pagination d-none" aria-label="Halaman riwayat pembelian">
            <button type="button" id="previousMedicineHistory" class="btn btn-outline-secondary" aria-label="Halaman riwayat sebelumnya"><i class="mdi mdi-chevron-left" aria-hidden="true"></i></button>
            <span id="medicineHistoryPage"></span>
            <button type="button" id="nextMedicineHistory" class="btn btn-outline-secondary" aria-label="Halaman riwayat berikutnya"><i class="mdi mdi-chevron-right" aria-hidden="true"></i></button>
        </nav>
        <button type="button" class="btn btn-outline-secondary medicine-history-close">Tutup</button>
    </footer>
</dialog>
