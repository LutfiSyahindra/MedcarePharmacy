<div class="modal fade purchase-type-modal" id="purchaseTypeModal" tabindex="-1"
    aria-labelledby="purchaseTypeTitle" aria-describedby="purchaseTypeDescription" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header purchase-type-header">
                <div>
                    <span class="purchase-type-eyebrow"><i class="mdi mdi-cart-arrow-down" aria-hidden="true"></i> PEMBELIAN BARU</span>
                    <h2 id="purchaseTypeTitle">Dari mana kebutuhan obat dipenuhi?</h2>
                    <p id="purchaseTypeDescription">Pilih jenis pembelian sesuai sumber barang untuk memulai pencatatan yang tepat.</p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup pilihan pembelian"></button>
            </div>
            <div class="modal-body purchase-type-body">
                <div class="purchase-type-options">
                    <button type="button" class="purchase-type-option" data-purchase-type="purchase_order">
                        <span class="purchase-type-icon"><i class="mdi mdi-truck-outline" aria-hidden="true"></i></span>
                        <span class="purchase-type-source">DISTRIBUTOR / SUBDISTRIBUTOR</span>
                        <strong>Purchase Order</strong>
                        <span class="purchase-type-description">Pesan obat dan barang melalui distributor atau subdistributor untuk memenuhi kebutuhan persediaan apotek.</span>
                        <span class="purchase-type-example"><i class="mdi mdi-information-outline" aria-hidden="true"></i> Untuk pemesanan ke pemasok resmi Anda.</span>
                        <span class="purchase-type-action">Buat Purchase Order <i class="mdi mdi-arrow-right" aria-hidden="true"></i></span>
                    </button>
                    <button type="button" class="purchase-type-option is-urgent" data-purchase-type="urgent">
                        <span class="purchase-type-icon"><i class="mdi mdi-lightning-bolt-outline" aria-hidden="true"></i></span>
                        <span class="purchase-type-source">APOTEK LAIN</span>
                        <strong>Pembelian Mendesak</strong>
                        <span class="purchase-type-description">Beli atau menempil obat dan barang dari apotek lain saat kebutuhan harus segera dipenuhi.</span>
                        <span class="purchase-type-example"><i class="mdi mdi-information-outline" aria-hidden="true"></i> Sumber barang adalah apotek lain, bukan distributor atau subdistributor.</span>
                        <span class="purchase-type-action">Catat Pembelian Mendesak <i class="mdi mdi-arrow-right" aria-hidden="true"></i></span>
                    </button>
                </div>
                <p class="purchase-type-footnote"><i class="mdi mdi-shield-check-outline" aria-hidden="true"></i> Jenis pembelian dan sumber barang akan tercatat bersama transaksi.</p>
            </div>
            <div class="modal-footer purchase-type-footer">
                <span>Pilih salah satu kartu untuk melanjutkan.</span>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
            </div>
        </div>
    </div>
</div>
