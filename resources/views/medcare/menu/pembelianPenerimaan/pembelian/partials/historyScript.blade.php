        const medicineHistoryDialog = document.getElementById('medicinePurchaseHistory');
        const medicineHistoryHome = medicineHistoryDialog.parentElement;
        let medicineHistoryRequest = null;
        let medicineHistorySequence = 0;
        let medicineHistoryId = '';
        let medicineHistoryDistributorId = '';
        let medicineHistoryPage = 1;
        let medicineHistoryRequestedPage = 1;
        let medicineHistoryOpener = null;
        let medicineHistoryCreating = false;
        const medicineHistoryItems = new Map();
        const medicineHistorySelectedItems = new Map();

        function setMedicineHistoryFiltersOpen(open) {
            $('#medicineHistoryFilterFields').toggleClass('is-open', open);
            $('#toggleMedicineHistoryFilters').attr('aria-expanded', String(open));
            if (!open) {
                $('#medicineHistorySearch').select2('close');
                $('#medicineHistoryDistributor').select2('close');
            }
        }

        function updateMedicineHistoryFilterSummary() {
            $('#medicineHistoryFilterSummary').text(medicineHistoryId && medicineHistoryDistributorId ? 'Distributor dan obat dipilih'
                : medicineHistoryDistributorId ? 'Distributor dipilih' : medicineHistoryId ? 'Obat dipilih' : 'Semua distributor dan obat');
        }

        function updateMedicineHistoryOrderSelection() {
            const selected = Array.from(medicineHistorySelectedItems.values());
            $('#medicineHistoryOrderTools').toggleClass('has-selection', selected.length > 0);
            $('#medicineHistorySelectedCount').text(selected.length
                ? `${medicineHistoryNumber(selected.length)} obat dipilih - ${selected[0].supplier}`
                : 'Belum ada obat dipilih');
            $('#clearMedicineHistorySelection').prop('disabled', medicineHistoryCreating || selected.length === 0);
            $('#createPurchaseOrderFromHistory').prop('disabled', medicineHistoryCreating || selected.length === 0);
            $('#medicineHistoryOrderAction').text(medicineHistoryCreating ? 'Menyiapkan PO...'
                : $('#pembelianModal').hasClass('show') ? 'Tambahkan ke PO' : 'Buat PO');
            $('#medicineHistorySearch, #medicineHistoryDistributor, .medicine-history-close').prop('disabled', medicineHistoryCreating);
            $('#resetMedicineHistorySearch').prop('disabled', medicineHistoryCreating || (!medicineHistoryId && !medicineHistoryDistributorId));
            $('#medicineHistoryList').html(Array.from(medicineHistoryItems.values()).map(medicineHistoryCard).join(''));
        }

        function toggleMedicineHistoryItem(id, checked) {
            if (medicineHistoryCreating) return;
            const item = medicineHistoryItems.get(String(id));
            if (!item || !item.can_create_po) return;
            const key = String(item.medicine_id);
            const supplier = medicineHistorySelectedItems.values().next().value;
            $('#medicineHistoryOrderError').text('');
            if (checked && supplier && supplier.supplier_id !== item.supplier_id) {
                $('#medicineHistoryOrderError').text('Pilih obat dari satu distributor untuk setiap PO. Hapus pilihan untuk mengganti distributor.');
            } else if (checked) {
                medicineHistorySelectedItems.set(key, item);
            } else if (medicineHistorySelectedItems.get(key)?.id === item.id) {
                medicineHistorySelectedItems.delete(key);
            }
            updateMedicineHistoryOrderSelection();
        }

        function medicineHistoryOrderEntries(items, existingIds = new Set()) {
            const supplierId = items[0]?.supplier_id;
            return items.filter(item => !existingIds.has(String(item.medicine_id))).map(item => {
                const medicine = medicineCatalogById.get(String(item.medicine_id));
                if (!item.can_create_po || !supplierId || item.supplier_id !== supplierId) {
                    throw new Error('Pilih obat dari satu distributor untuk setiap PO.');
                }
                if (!medicine) throw new Error(`Obat ${item.medicine_name} tidak tersedia di master obat. Periksa kembali master obat.`);
                const conversion = Number(item.conversion);
                if (!(conversion > 0) || !Number.isFinite(conversion) || !Number.isFinite(Number(item.price)) || Number(item.price) < 0) {
                    throw new Error(`Harga atau konversi satuan ${item.medicine_name} tidak valid. Periksa kembali data riwayat.`);
                }
                const normalize = value => String(value || '').trim().toLocaleLowerCase('id-ID');
                if (item.stock_unit && normalize(item.stock_unit) !== normalize(medicine.satuan?.nama)) {
                    throw new Error(`Satuan dasar ${item.medicine_name} telah berubah. Tambahkan obat tersebut melalui formulir PO agar harganya dapat diperiksa kembali.`);
                }
                const units = medicineUnitCache.get(String(item.medicine_id)) || [];
                const unit = units.find(unit => Math.abs(Number(unit.konversi) - conversion) < 0.00001
                    && normalize(unit.satuan?.nama) === normalize(item.purchase_unit));
                return {
                    medicine, qty: 1, price: Number(item.price) / conversion,
                    unitId: unit?.id, discounts: item.discounts, tax: item.tax_percent
                };
            });
        }

        async function createPurchaseOrderFromHistory() {
            if (medicineHistoryCreating || purchaseSaveInProgress || purchaseAddingItems || purchaseLoadingDetails) return;
            const items = Array.from(medicineHistorySelectedItems.values());
            if (!items.length) return;
            medicineHistoryCreating = true;
            $('#medicineHistoryOrderError').text('');
            updateMedicineHistoryOrderSelection();
            try {
                const hasForm = $('#pembelianModal').hasClass('show');
                const session = purchaseEntrySession;
                if (!hasForm && purchaseRecoveryStore.read()) {
                    throw new Error('Masih ada cadangan isian PO. Tutup riwayat lalu pulihkan atau hapus cadangan tersebut sebelum membuat PO baru.');
                }
                await Promise.all([getMedicineCatalog(), Promise.resolve(purchaseDistributorsRequest)]);
                if (session !== purchaseEntrySession) throw new Error('Formulir PO telah berubah. Buka kembali riwayat lalu ulangi pilihan obat.');
                const supplierId = String(items[0].supplier_id);
                if (!DistributorSelect.find(`option[value="${supplierId}"]`).length) {
                    throw new Error('Distributor tidak tersedia untuk PO. Periksa master distributor terlebih dahulu.');
                }
                if (hasForm && (isUrgentPurchase() || (DistributorSelect.val() && String(DistributorSelect.val()) !== supplierId))) {
                    throw new Error('Distributor pilihan berbeda dengan formulir yang sedang dibuka. Gunakan distributor yang sama untuk menambahkan obat ke PO ini.');
                }
                await preloadMedicineUnits(items.map(item => item.medicine_id));
                if (session !== purchaseEntrySession) throw new Error('Formulir PO telah berubah. Buka kembali riwayat lalu ulangi pilihan obat.');
                const entries = medicineHistoryOrderEntries(items, hasForm ? currentDetailMedicineIds() : new Set());
                if (!entries.length) throw new Error('Semua obat yang dipilih sudah ada di PO. Ubah jumlahnya langsung pada formulir PO.');
                medicineHistoryDialog.close();
                if (!hasForm) {
                    if ($('#pembelianModalDetail').hasClass('show')) {
                        await new Promise(resolve => $('#pembelianModalDetail').one('hidden.bs.modal', resolve).modal('hide'));
                    }
                    editMode = false;
                    purchaseCreateKind = 'purchase_order';
                    purchaseHistoryOpening = true;
                    try {
                        await new Promise(resolve => $('#pembelianModal').one('shown.bs.modal', resolve).modal('show'));
                    } finally {
                        purchaseHistoryOpening = false;
                    }
                }
                if (!hasForm || !DistributorSelect.val()) DistributorSelect.val(supplierId).trigger('change');
                await appendPurchaseEntries(entries);
                medicineHistorySelectedItems.clear();
            } catch (error) {
                const message = error instanceof Error ? error.message : 'Data PO gagal disiapkan. Periksa koneksi lalu coba lagi.';
                if (medicineHistoryDialog.open) $('#medicineHistoryOrderError').text(message);
                else Swal.fire({ icon: 'error', title: 'PO belum dapat disiapkan', text: message });
            } finally {
                medicineHistoryCreating = false;
                updateMedicineHistoryOrderSelection();
            }
        }

        function initMedicineHistoryFilter(selector, type, placeholder, searchPlaceholder) {
            $(selector).select2({
                placeholder,
                allowClear: true,
                width: '100%',
                dropdownParent: $('#medicinePurchaseHistory'),
                maximumInputLength: 150,
                ajax: {
                    url: '{{ route("pembelian.medicinePurchaseHistoryOptions") }}',
                    dataType: 'json',
                    delay: 250,
                    timeout: 15000,
                    data: params => ({ type, search: params.term || '', page: params.page || 1 })
                },
                language: {
                    noResults: () => type === 'medicine' ? 'Obat tidak ditemukan dalam riwayat' : 'Distributor tidak ditemukan dalam riwayat',
                    searching: () => 'Mencari...',
                    loadingMore: () => 'Memuat pilihan lainnya...',
                    errorLoading: () => 'Pilihan gagal dimuat. Silakan coba lagi.',
                    inputTooLong: () => 'Maksimal 150 karakter'
                }
            }).on('select2:open', function() {
                $('#medicinePurchaseHistory .select2-container--open .select2-search__field')
                    .attr('placeholder', searchPlaceholder).trigger('focus');
            }).on('change', applyMedicineHistorySearch);
        }

        initMedicineHistoryFilter('#medicineHistorySearch', 'medicine', 'Semua obat', 'Ketik nama atau kode obat...');
        initMedicineHistoryFilter('#medicineHistoryDistributor', 'distributor', 'Semua distributor', 'Ketik nama atau kode distributor...');

        function setMedicineHistorySelection(medicine = null) {
            const select = $('#medicineHistorySearch');
            select.empty().append(new Option('', ''));
            if (medicine) {
                const label = medicine.code ? `${medicine.code} - ${medicine.name}` : medicine.name;
                select.append(new Option(label, String(medicine.id), true, true));
            }
            select.val(medicine ? String(medicine.id) : null).trigger('change.select2');
        }

        function medicineHistoryNumber(value) {
            return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
        }

        function medicineHistoryDate(value) {
            const parts = String(value || '').split('-').map(Number);
            if (parts.length !== 3 || parts.some(part => !Number.isFinite(part))) return escapeHtml(value || '-');
            return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
                .format(new Date(parts[0], parts[1] - 1, parts[2]));
        }

        function medicineHistoryCard(item) {
            const unit = escapeHtml(item.purchase_unit);
            const discounts = item.discounts.filter(value => Number(value) > 0);
            const discountLabel = discounts.length
                ? discounts.map(value => `<b>${medicineHistoryNumber(value)}%</b>`).join('<span aria-hidden="true">&rarr;</span>')
                : '<b>Tanpa diskon</b>';
            const stockPrice = item.net_stock_price !== null && item.stock_unit && item.stock_unit !== item.purchase_unit
                ? `<small>Setara ${formatRupiah(item.net_stock_price)} / ${escapeHtml(item.stock_unit)}</small>` : '';
            const selected = medicineHistorySelectedItems.get(String(item.medicine_id))?.id === item.id;
            const selectedSupplier = medicineHistorySelectedItems.values().next().value;
            const disabled = medicineHistoryCreating || !item.can_create_po || (selectedSupplier && selectedSupplier.supplier_id !== item.supplier_id);
            const selectionHint = !item.can_create_po ? 'PO memerlukan distributor dan konversi satuan yang valid.'
                : disabled && !medicineHistoryCreating ? 'Pilih obat dari distributor yang sama. Hapus pilihan untuk mengganti distributor.' : 'Pilih riwayat ini untuk PO';
            return `<article class="medicine-history-card${selected ? ' is-selected' : ''}">
                <label class="medicine-history-pick" title="${escapeHtml(selectionHint)}">
                    <input type="checkbox" class="form-check-input medicine-history-pick-input" id="medicineHistoryPick${escapeHtml(item.id)}"
                        data-history-id="${escapeHtml(item.id)}" aria-label="Pilih ${escapeHtml(item.medicine_name)} dari ${escapeHtml(item.supplier)} untuk PO"
                        ${selected ? 'checked' : ''} ${disabled ? 'disabled' : ''}>
                    <span>${!item.can_create_po ? 'Tidak tersedia untuk PO' : selected ? 'Dipilih untuk PO' : 'Pilih untuk PO'}</span>
                </label>
                <div class="medicine-history-card-heading">
                    <div><h6>${escapeHtml(item.medicine_name)}</h6><small>${escapeHtml(item.medicine_code)}</small>
                        <div class="medicine-history-supplier"><i class="mdi mdi-truck-outline" aria-hidden="true"></i> ${escapeHtml(item.supplier)}</div>
                        <small>${escapeHtml(item.branch || '-')} &middot; ${medicineHistoryNumber(item.quantity)} ${unit}</small>
                    </div>
                    <time class="medicine-history-date" datetime="${escapeHtml(item.date)}">${medicineHistoryDate(item.date)}</time>
                </div>
                <dl class="medicine-history-prices">
                    <div><dt>Harga beli / ${unit}</dt><dd>${formatRupiah(item.price)}<small>Sebelum diskon</small></dd></div>
                    <div><dt>Potongan / ${unit}</dt><dd>${formatRupiah(item.discount_per_unit)}<small>Diskon efektif ${medicineHistoryNumber(item.effective_discount)}%</small></dd></div>
                    <div class="medicine-history-net"><dt>Setelah diskon / ${unit}</dt><dd>${formatRupiah(item.net_price)}${stockPrice}<small>Belum termasuk PPN ${medicineHistoryNumber(item.tax_percent)}%</small></dd></div>
                </dl>
                <div class="medicine-history-discounts"><span>Diskon berurutan</span>${discountLabel}</div>
                <details class="medicine-history-documents"><summary>Nomor dokumen &amp; total potongan</summary>
                    <dl><dt>Penerimaan</dt><dd>${escapeHtml(item.receipt_number)}</dd>
                        <dt>Faktur</dt><dd>${escapeHtml(item.invoice_number || '-')}</dd>
                        <dt>Nomor PO</dt><dd>${escapeHtml(item.po_number)}</dd>
                        <dt>Batch</dt><dd>${escapeHtml(item.batch || '-')}</dd>
                        <dt>Total potongan</dt><dd>${formatRupiah(item.discount_total)} untuk ${medicineHistoryNumber(item.quantity)} ${unit}</dd>
                    </dl>
                </details>
            </article>`;
        }

        function cancelMedicineHistoryRequest() {
            medicineHistorySequence++;
            medicineHistoryRequest?.abort();
            medicineHistoryRequest = null;
        }

        function medicineHistoryLoading() {
            medicineHistoryItems.clear();
            $('#medicineHistoryList').empty().attr('aria-busy', 'true');
            $('#medicineHistoryStatus').text('Memuat riwayat pembelian...');
            $('#retryMedicineHistory, #medicineHistoryPagination').addClass('d-none');
            $('#medicineHistoryCount').text('');
            $('#medicineHistoryMobileCount').text('');
        }

        function updateMedicineHistoryHeading(medicine = null) {
            $('#medicinePurchaseHistoryTitle').text(medicine?.name || 'Semua Obat yang Pernah Dibeli');
            $('#medicinePurchaseHistoryCode').text(medicine?.code || 'Harga beli, diskon, dan distributor seluruh obat');
            $('#showAllMedicineHistory').toggleClass('d-none', !medicineHistoryId);
        }

        function loadMedicineHistory(page = 1) {
            cancelMedicineHistoryRequest();
            const sequence = medicineHistorySequence;
            medicineHistoryRequestedPage = page;
            medicineHistoryLoading();
            const data = { page };
            if (medicineHistoryId) data.medicine_id = medicineHistoryId;
            if (medicineHistoryDistributorId) data.distributor_id = medicineHistoryDistributorId;
            medicineHistoryRequest = $.ajax({
                url: '{{ route("pembelian.medicinePurchaseHistory") }}',
                data, dataType: 'json', timeout: 15000,
                success: function(response) {
                    if (sequence !== medicineHistorySequence || !medicineHistoryDialog.open) return;
                    medicineHistoryPage = response.pagination.current_page;
                    updateMedicineHistoryHeading(response.medicine);
                    setMedicineHistorySelection(response.medicine);
                    medicineHistoryItems.clear();
                    response.data.forEach(item => medicineHistoryItems.set(String(item.id), item));
                    updateMedicineHistoryOrderSelection();
                    const total = response.pagination.total;
                    const emptyMessage = medicineHistoryId || medicineHistoryDistributorId
                        ? 'Tidak ada riwayat pembelian yang cocok dengan filter obat dan distributor. Coba ubah atau reset filter.'
                        : 'Belum ada riwayat pembelian yang sudah diposting di cabang yang dapat Anda akses.';
                    $('#medicineHistoryStatus').text(total === 0 ? emptyMessage
                        : response.data.length === 0 ? 'Tidak ada transaksi pada halaman ini.' : '');
                    $('#medicineHistoryCount').text(total === 0 ? '0 hasil'
                        : response.data.length === 0 ? `${medicineHistoryNumber(total)} item pembelian`
                        : `${medicineHistoryNumber(response.pagination.from)}-${medicineHistoryNumber(response.pagination.to)} dari ${medicineHistoryNumber(total)} item pembelian`);
                    $('#medicineHistoryMobileCount').text(total === 0 ? '0 hasil'
                        : response.data.length === 0 ? `${medicineHistoryNumber(total)} item`
                        : `${medicineHistoryNumber(response.pagination.from)}-${medicineHistoryNumber(response.pagination.to)} / ${medicineHistoryNumber(total)}`);
                    $('#medicineHistoryPage').text(`${medicineHistoryPage} / ${response.pagination.last_page}`);
                    $('#previousMedicineHistory').prop('disabled', medicineHistoryPage <= 1);
                    $('#nextMedicineHistory').prop('disabled', medicineHistoryPage >= response.pagination.last_page);
                    $('#medicineHistoryPagination').toggleClass('d-none', response.pagination.last_page <= 1);
                    medicineHistoryDialog.querySelector('.medicine-history-body').scrollTop = 0;
                },
                error: function(xhr, status) {
                    if (status === 'abort' || sequence !== medicineHistorySequence || !medicineHistoryDialog.open) return;
                    $('#medicineHistoryStatus').text(xhr.status === 401 || xhr.status === 419
                        ? 'Sesi telah berakhir. Muat ulang halaman dan masuk kembali untuk melihat riwayat.'
                        : 'Riwayat pembelian gagal dimuat. Silakan coba lagi.');
                    $('#retryMedicineHistory').removeClass('d-none');
                },
                complete: function() {
                    if (sequence !== medicineHistorySequence) return;
                    $('#medicineHistoryList').attr('aria-busy', 'false');
                    medicineHistoryRequest = null;
                }
            });
        }

        function resetMedicineHistorySearch() {
            medicineHistoryId = '';
            medicineHistoryDistributorId = '';
            setMedicineHistorySelection();
            $('#medicineHistoryDistributor').val(null).trigger('change.select2');
            $('#resetMedicineHistorySearch').prop('disabled', true);
            updateMedicineHistoryFilterSummary();
        }

        function applyMedicineHistorySearch() {
            medicineHistoryId = String($('#medicineHistorySearch').val() || '');
            medicineHistoryDistributorId = String($('#medicineHistoryDistributor').val() || '');
            updateMedicineHistoryFilterSummary();
            $('#resetMedicineHistorySearch').prop('disabled', !medicineHistoryId && !medicineHistoryDistributorId);
            if (!medicineHistoryDialog.open) return;
            loadMedicineHistory();
        }

        function openMedicineHistory(id, opener) {
            if (purchaseSaveInProgress) return;
            medicineHistoryOpener = opener;
            resetMedicineHistorySearch();
            medicineHistorySelectedItems.clear();
            medicineHistoryItems.clear();
            $('#medicineHistoryOrderError').text('');
            medicineHistoryId = id ? String(id) : '';
            updateMedicineHistoryFilterSummary();
            setMedicineHistoryFiltersOpen(false);
            const medicine = medicineCatalogById.get(medicineHistoryId);
            if (medicineHistoryId) {
                setMedicineHistorySelection({ id: medicineHistoryId, name: medicine?.nama_obat || 'Obat terpilih', code: medicine?.kode_obat || '' });
                $('#resetMedicineHistorySearch').prop('disabled', false);
            }
            updateMedicineHistoryHeading(medicine ? { name: medicine.nama_obat, code: medicine.kode_obat } : null);
            // Keep focus inside the active Bootstrap modal while the native dialog is open.
            const activeModal = opener.closest('.modal.show');
            (activeModal || medicineHistoryHome).appendChild(medicineHistoryDialog);
            medicineHistoryDialog.showModal();
            updateMedicineHistoryOrderSelection();
            loadMedicineHistory();
        }

        $('#openMedicinePurchaseHistory').on('click', function() { openMedicineHistory(null, this); });
        $('#toggleMedicineHistoryFilters').on('click', function() {
            setMedicineHistoryFiltersOpen(!$('#medicineHistoryFilterFields').hasClass('is-open'));
        });
        $('#showAllMedicineHistory').on('click', function() {
            setMedicineHistorySelection();
            applyMedicineHistorySearch();
        });
        $('#medicineHistorySearchForm').on('submit', function(event) {
            event.preventDefault();
            applyMedicineHistorySearch();
        });
        $('#resetMedicineHistorySearch').on('click', function() {
            resetMedicineHistorySearch();
            loadMedicineHistory();
        });
        $(document).on('click', '.purchase-open-history', function() {
            const medicineId = this.dataset.medicineId || $(this).closest('.detail-item').find('[name="obat_id[]"]').val();
            if (medicineId) openMedicineHistory(medicineId, this);
        });
        $('.medicine-history-close').on('click', function() { medicineHistoryDialog.close(); });
        $('#medicineHistoryList').on('change', '.medicine-history-pick-input', function() {
            toggleMedicineHistoryItem(this.dataset.historyId, this.checked);
            $(`#medicineHistoryPick${this.dataset.historyId}`).trigger('focus');
        });
        $('#clearMedicineHistorySelection').on('click', function() {
            if (medicineHistoryCreating) return;
            medicineHistorySelectedItems.clear();
            $('#medicineHistoryOrderError').text('');
            updateMedicineHistoryOrderSelection();
        });
        $('#createPurchaseOrderFromHistory').on('click', createPurchaseOrderFromHistory);
        medicineHistoryDialog.addEventListener('cancel', function(event) {
            if (medicineHistoryCreating) event.preventDefault();
        });
        medicineHistoryDialog.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') event.stopPropagation();
        });
        medicineHistoryDialog.addEventListener('close', function() {
            $('#medicineHistorySearch').select2('close');
            $('#medicineHistoryDistributor').select2('close');
            cancelMedicineHistoryRequest();
            medicineHistoryHome.appendChild(medicineHistoryDialog);
            if (medicineHistoryOpener?.isConnected) medicineHistoryOpener.focus({ preventScroll: true });
        });
        $('#retryMedicineHistory').on('click', function() { loadMedicineHistory(medicineHistoryRequestedPage); });
        $('#previousMedicineHistory').on('click', function() { loadMedicineHistory(Math.max(1, medicineHistoryPage - 1)); });
        $('#nextMedicineHistory').on('click', function() { loadMedicineHistory(medicineHistoryPage + 1); });
