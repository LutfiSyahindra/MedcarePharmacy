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
        <button type="button" id="toggleMedicineHistoryFilters" class="medicine-history-filter-toggle"
            aria-expanded="false" aria-controls="medicineHistoryFilterFields">
            <i class="mdi mdi-filter-variant" aria-hidden="true"></i>
            <span>Filter</span>
            <span id="medicineHistoryFilterSummary" class="medicine-history-filter-summary">Semua distributor dan obat</span>
            <i class="mdi mdi-chevron-down medicine-history-filter-chevron" aria-hidden="true"></i>
        </button>
        <div id="medicineHistoryFilterFields" class="medicine-history-filter-fields">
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
    </div>
    <div class="medicine-history-body">
        <details class="medicine-history-help">
            <summary><i class="mdi mdi-information-outline" aria-hidden="true"></i> Panduan memilih obat &amp; harga</summary>
            <p id="medicinePurchaseHistoryHint" class="medicine-history-hint">Centang obat dari satu distributor untuk membuat PO. Pilihan tetap tersimpan saat mencari atau berpindah halaman. Harga dan diskon mengikuti riwayat yang dipilih; jumlah dan satuan dapat diubah pada formulir PO. Harga setelah diskon belum termasuk PPN dan biaya lain.</p>
        </details>
        <div id="medicineHistoryStatus" class="medicine-history-status" role="status" aria-live="polite"></div>
        <button type="button" id="retryMedicineHistory" class="btn btn-outline-primary d-none">Coba lagi</button>
        <div id="medicineHistoryList" class="medicine-history-list" aria-busy="false"></div>
    </div>
    <div id="medicineHistoryOrderTools" class="medicine-history-order-tools">
        <div class="medicine-history-order-summary">
            <span id="medicineHistorySelectedCount" role="status" aria-live="polite">Belum ada obat dipilih</span>
        </div>
        <button type="button" id="clearMedicineHistorySelection" class="btn btn-outline-secondary" aria-label="Hapus semua pilihan obat" title="Hapus semua pilihan obat" disabled>
            <i class="mdi mdi-close" aria-hidden="true"></i><span class="medicine-history-clear-label"> Hapus pilihan</span>
        </button>
        <button type="button" id="createPurchaseOrderFromHistory" class="btn btn-primary" disabled>
            <i class="mdi mdi-cart-plus" aria-hidden="true"></i> <span id="medicineHistoryOrderAction">Buat PO</span>
        </button>
        <span id="medicineHistoryOrderError" class="medicine-history-order-error text-danger" role="alert"></span>
    </div>
    <footer class="medicine-history-footer">
        <span id="medicineHistoryCount" role="status" aria-live="polite"></span>
        <span id="medicineHistoryMobileCount" class="medicine-history-mobile-count" aria-hidden="true"></span>
        <nav id="medicineHistoryPagination" class="medicine-history-pagination d-none" aria-label="Halaman riwayat pembelian">
            <button type="button" id="previousMedicineHistory" class="btn btn-outline-secondary" aria-label="Halaman riwayat sebelumnya"><i class="mdi mdi-chevron-left" aria-hidden="true"></i></button>
            <span id="medicineHistoryPage"></span>
            <button type="button" id="nextMedicineHistory" class="btn btn-outline-secondary" aria-label="Halaman riwayat berikutnya"><i class="mdi mdi-chevron-right" aria-hidden="true"></i></button>
        </nav>
        <button type="button" class="btn btn-outline-secondary medicine-history-close">Tutup</button>
    </footer>
</dialog>
