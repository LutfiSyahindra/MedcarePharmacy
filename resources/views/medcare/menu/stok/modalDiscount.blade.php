<div class="modal fade" id="stockDiscountModal" tabindex="-1" aria-labelledby="stockDiscountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="stockDiscountForm" class="stock-discount-form">
                <div class="modal-header">
                    <h5 class="modal-title" id="stockDiscountModalLabel">Atur Diskon Barang Terposting</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Pilih barang atau kelompok barang untuk mengubah penerima manfaat diskon pada stok yang masih tersedia dari penerimaan terposting.</p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="stockDiscountBranch">Cabang</label>
                            <select id="stockDiscountBranch" class="form-select" required>
                                @if (($discountBranches ?? collect())->count() !== 1)
                                    <option value="">Pilih cabang</option>
                                @endif
                                @foreach ($discountBranches ?? [] as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="stockDiscountLevel">Target perubahan</label>
                            <select id="stockDiscountLevel" class="form-select" required>
                                <option value="obat">Per Barang</option>
                                <option value="golongan">Per Golongan</option>
                                <option value="main_golongan">Per Main Golongan</option>
                                <option value="sub_golongan">Per Sub Golongan</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="stockDiscountRecipient">Diskon diberikan untuk</label>
                            <select id="stockDiscountRecipient" class="form-select" required>
                                <option value="">Pilih penerima diskon</option>
                                <option value="pasien">Pasien</option>
                                <option value="apotek">Apotek</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="stockDiscountReferences">Barang / kelompok yang dipilih</label>
                            <select id="stockDiscountReferences" class="form-select" multiple required></select>
                            <div class="form-text">Dapat memilih beberapa target sekaligus. Perubahan berlaku pada seluruh batch terposting yang masih memiliki stok di cabang ini.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="stockDiscountReason">Alasan perubahan</label>
                            <textarea id="stockDiscountReason" class="form-control" rows="2" maxlength="1000" placeholder="Contoh: koreksi penerima diskon saat posting"></textarea>
                        </div>
                    </div>
                    <p class="small mt-3 mb-0">HPP dan harga yang mengikuti margin batch akan dihitung ulang. Harga jual manual dan harga kemasan yang sudah ditetapkan tetap dipertahankan. Qty stok, faktur, pembayaran, dan transaksi penjualan yang sudah selesai tetap mengikuti catatannya.</p>
                    <div id="stockDiscountMessage" class="small mt-3" role="status" aria-live="polite"></div>
                    <div id="stockDiscountPreview" class="mt-3 d-none">
                        <div class="stock-discount-preview-table table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr>
                                    <th>Barang</th><th>Batch / Penerimaan</th><th>Stok</th>
                                    <th>Diskon Sebelum</th><th>Diskon Sesudah</th>
                                    <th>HPP Sebelum → Sesudah</th><th>Harga Jual per Satuan</th>
                                </tr></thead>
                                <tbody id="stockDiscountRows"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="stockDiscountPreviewButton" class="btn btn-outline-primary" formnovalidate>Pratinjau Perubahan</button>
                    <button type="button" id="stockDiscountApplyButton" class="btn btn-primary" disabled>Simpan Perubahan Diskon</button>
                </div>
            </form>
        </div>
    </div>
</div>
