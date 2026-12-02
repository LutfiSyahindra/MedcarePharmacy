<script src="{{ asset('assets/vendors/moment/moment.min.js') }}"></script>
<script>
    $(document).ready(function() {
        const selectedPurchaseOrderId = @json($selectedPurchaseOrder?->id);
        const initialReceiptId = @json($initialReceiptId);
        let editMode = false;
        let receiveDateStart = selectedPurchaseOrderId ? '' : moment().startOf('month').format('YYYY-MM-DD');
        let receiveDateEnd = selectedPurchaseOrderId ? '' : moment().endOf('month').format('YYYY-MM-DD');
        let receiveDatePicker = null;
        let receiveMedicineId = '';
        let paymentPreset = 'none';
        let supplierCompensationAvailable = 0;
        let currentPoAdditionalCost = 0;
        let currentPoTotalQty = 0;
        let pendingReceiptPo = null;
        let pendingInvoiceMode = '';
        let receiptInvoiceMode = '';
        let receiptSaving = false;
        let receiptDirty = false;
        let receiptAllowClose = false;
        let currentReceiptPo = null;
        let receiveRowFilter = 'all';
        let pickerSelection = null;
        let pickerInvoiceMode = '';
        let pickerDetail = null;
        let pickerBusy = false;
        let pickerListRequest = null;
        let pickerDetailRequest = null;
        let pickerCreateRequest = null;
        let pickerQuery = '';
        let pickerOrderQuery = '';
        let pickerMedicineId = '';
        let pickerMedicines = new Map();

        $.ajaxSetup({
            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
            }
        });

        const receiveDateControl = flatpickr("#receive-date", {
            wrap: true,
            dateFormat: "d-m-Y",
            defaultDate: moment().format('DD-MM-YYYY')
        });

        const invoiceDateControl = flatpickr("#invoice-date", {
            wrap: true,
            dateFormat: "d-m-Y",
            defaultDate: moment().format('DD-MM-YYYY')
        });

        const invoiceDueDateControl = flatpickr("#invoice-due-date", {
            wrap: true,
            dateFormat: "d-m-Y"
        });

        function formatRupiah(value) {
            formatRupiah.formatter ??= new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0,
                maximumFractionDigits: 2
            });
            return formatRupiah.formatter.format(Number(value) || 0);
        }

        function formatDecimal(value, minimumFractionDigits = 0, maximumFractionDigits = 2) {
            formatDecimal.formatters ??= new Map();
            let key = `${minimumFractionDigits}:${maximumFractionDigits}`;
            if (!formatDecimal.formatters.has(key)) {
                formatDecimal.formatters.set(key, new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits, maximumFractionDigits
                }));
            }
            return formatDecimal.formatters.get(key).format(Number(value) || 0);
        }

        function escapeHtml(value) {
            return String(value ?? '-').replace(/[&<>"']/g, function(character) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                } [character];
            });
        }

        function formatDateDisplay(value) {
            if (!value) {
                return '-';
            }

            if (/^\d{2}-\d{2}-\d{4}$/.test(value)) {
                return value;
            }

            let date = moment(value);
            return date.isValid() ? date.format('DD-MM-YYYY') : (value || '-');
        }

        function formatDateInput(value) {
            if (!value) {
                return '';
            }

            if (/^\d{2}-\d{2}-\d{4}$/.test(value)) {
                return value;
            }

            let date = moment(value);
            return date.isValid() ? date.format('DD-MM-YYYY') : value;
        }

        function roundMoney(value) {
            let numeric = Number(value) || 0;
            let [coefficient, exponent = '0'] = String(numeric).split('e');
            let shifted = Number(`${coefficient}e${Number(exponent) + 2}`);
            // Preserve half-cent rounding when floating-point arithmetic lands just below the midpoint.
            return Math.round(shifted + Number.EPSILON * Math.abs(shifted)) / 100;
        }

        function formatMoneyInputValue(value) {
            let numeric = typeof value === 'string' ? parseCurrencyValue(value) : (Number(value) || 0);
            return roundMoney(numeric).toFixed(2);
        }

        function parseCurrencyValue(value) {
            if (typeof value === 'number') {
                return Math.max(0, Number.isFinite(value) ? value : 0);
            }

            let normalized = String(value || '')
                .replace(/[^\d,.-]/g, '')
                .replace(/(?!^)-/g, '')
                .trim();

            if (!normalized || normalized === '-' || normalized === ',' || normalized === '.') {
                return 0;
            }

            let negative = normalized.startsWith('-');
            normalized = normalized.replace(/-/g, '');

            if (normalized.includes(',')) {
                normalized = normalized.replace(/\./g, '').replace(',', '.');
            } else {
                let parts = normalized.split('.');
                if (parts.length > 2 || (parts.length === 2 && parts[1].length === 3)) {
                    normalized = parts.join('');
                }
            }

            let parsed = Number(`${negative ? '-' : ''}${normalized}`);
            return Math.max(0, Number.isFinite(parsed) ? parsed : 0);
        }

        function moneyEditValue(value) {
            let numeric = parseCurrencyValue(value);
            let fixed = formatMoneyInputValue(numeric);
            return fixed.endsWith('.00') ? fixed.slice(0, -3) : fixed;
        }

        function invoiceMoneyInput(name) {
            return $(`input[name="${name}"].invoice-money, input[data-invoice-field="${name}"].invoice-money`);
        }

        function setMoneyInput(name, value) {
            setMoneyElement(invoiceMoneyInput(name), value);
        }

        function getMoneyInput(name) {
            return parseCurrencyValue(invoiceMoneyInput(name).first().val());
        }

        function setMoneyElement(input, value) {
            input.val(formatRupiah(value)).data('raw-value', formatMoneyInputValue(value));
        }

        function updateInvoicePaymentUi(payableTotal, paid, debt, status) {
            let paidPercent = payableTotal > 0 ? Math.min(100, (paid / payableTotal) * 100) : 0;

            $('#invoiceBoardTotal').text(formatRupiah(payableTotal));
            $('#invoiceBoardHint').text(payableTotal > 0
                ? `${paymentStatusLabel(status)} · Dibayar ${formatRupiah(paid)} · Sisa ${formatRupiah(debt)} (${paidPercent.toFixed(0)}%)`
                : 'Nilai dihitung otomatis dari item yang diterima.');
            $('#invoicePaymentStatusText').text(`Status: ${paymentStatusLabel(status)}`);

            $('.receive-payment-action').removeClass('is-active');
            if (status === 'belum_dibayar') {
                $('.receive-payment-action[data-payment-action="none"]').addClass('is-active');
            } else if (status === 'sebagian' && payableTotal > 0 && Math.abs(paid - (payableTotal / 2)) < 0.01) {
                $('.receive-payment-action[data-payment-action="half"]').addClass('is-active');
            } else if (status === 'lunas') {
                $('.receive-payment-action[data-payment-action="full"]').addClass('is-active');
            }
        }

        function serializePenerimaanForm() {
            let form = $('#penerimaanForm');
            let originals = [];

            form.find('.invoice-money, .receive-price').each(function() {
                let input = $(this);
                originals.push([input, input.val()]);
                input.val(formatMoneyInputValue(parseCurrencyValue(input.val())));
            });

            let payload = form.serialize();

            originals.forEach(function(item) {
                item[0].val(item[1]);
            });

            return payload;
        }

        function penerimaanJsonPayload(serialized) {
            let payload = {};
            new URLSearchParams(serialized).forEach(function(value, name) {
                if (name.endsWith('[]')) {
                    let field = name.slice(0, -2);
                    (payload[field] ??= []).push(value);
                } else {
                    payload[name] = value;
                }
            });
            return JSON.stringify(payload);
        }

        function showReceiptSaveError(xhr, textStatus) {
            $('#receiveSaveStatus').removeClass('is-dirty is-saving is-saved is-error')
                .addClass('is-error').text('Status simpan belum terkonfirmasi. Periksa pesannya.');
            let response = xhr?.responseJSON;
            let errors = response?.errors || {};
            let firstError = Object.values(errors)[0]?.[0];
            let message = firstError || response?.message || 'Penerimaan belum bisa disimpan. Periksa isian lalu coba lagi.';
            if (xhr?.status === 401 || xhr?.status === 419) {
                message = 'Sesi telah berakhir. Isian tetap ada di form. Simpan salinan isian sebelum memuat ulang halaman dan masuk kembali.';
            } else if (textStatus === 'parsererror' || !xhr?.status || xhr.status >= 500) {
                message = firstError || response?.message ||
                    'Penyimpanan belum dapat dipastikan karena respons server tidak lengkap. Isian tetap ada di form. Periksa daftar penerimaan sebelum mencoba lagi.';
            }
            Swal.fire({ icon: 'error', title: 'Penyimpanan belum berhasil dikonfirmasi', text: message });
        }

        function paymentStatusLabel(status) {
            const labels = {
                belum_dibayar: 'Belum Dibayar',
                sebagian: 'Sebagian',
                lunas: 'Lunas'
            };

            return labels[status] || '-';
        }

        function paymentStatusFromAmounts(total, paid) {
            total = Number(total) || 0;
            paid = Number(paid) || 0;

            if (total <= 0 || paid <= 0) {
                return 'belum_dibayar';
            }

            return paid >= total ? 'lunas' : 'sebagian';
        }

        function getInitials(value) {
            let words = String(value || '-').trim().split(/\s+/).filter(Boolean);
            return words.slice(0, 2).map(word => word.charAt(0)).join('') || '-';
        }

        function conversionText(qty, conversion, purchaseUnit, stockUnit) {
            let stockQty = (Number(qty) || 0) * (Number(conversion) || 1);
            return `${Number(qty || 0).toLocaleString('id-ID')} ${purchaseUnit || 'satuan'} = ${stockQty.toLocaleString('id-ID')} ${stockUnit || 'satuan stok'}`;
        }

        function batchOptionLabel(batch) {
            if (batch.text) {
                return batch.text;
            }

            return `${batch.no_batch || '-'} | ED ${formatDateDisplay(batch.expired_date)} | Diskon ${formatDecimal(batch.diskon, 0, 2)}% | PPN ${formatDecimal(batch.ppn, 0, 2)}% | Stok ${formatDecimal(batch.qty, 0, 2)}`;
        }

        function normalizedPercent(value) {
            return roundMoney(Math.min(100, Math.max(0, Number(value) || 0)));
        }

        function normalizedDiscount(value) {
            return normalizedPercent(value);
        }

        function tieredDiscountNet(grossAmount, discount1, discount2, discount3) {
            let netAmount = Math.max(0, Number(grossAmount) || 0);

            [discount1, discount2, discount3].forEach(function(discount) {
                netAmount *= 1 - (normalizedDiscount(discount) / 100);
            });

            return roundMoney(netAmount);
        }

        function effectiveTieredDiscount(discount1, discount2, discount3) {
            let remainingFactor = 1;

            [discount1, discount2, discount3].forEach(function(discount) {
                remainingFactor *= 1 - (normalizedDiscount(discount) / 100);
            });

            return roundMoney((1 - remainingFactor) * 100);
        }

        function sameDiscount(left, right) {
            return samePercent(left, right);
        }

        function samePercent(left, right) {
            return Math.abs(normalizedPercent(left) - normalizedPercent(right)) < 0.00001;
        }

        function receiveBatchOptionsHtml(batchOptions, selectedBatchId) {
            let options = ['<option value="">Input manual / batch baru</option>'];

            (batchOptions || []).forEach(function(batch) {
                let selected = String(batch.id) === String(selectedBatchId) ? ' selected' : '';
                options.push(
                    `<option value="${escapeHtml(batch.id)}"${selected}` +
                    ` data-batch="${escapeHtml(batch.no_batch || '')}"` +
                    ` data-expired="${escapeHtml(batch.expired_date || '')}"` +
                    ` data-qty="${Number(batch.qty) || 0}"` +
                    ` data-harga="${Number(batch.harga_beli) || 0}"` +
                    ` data-diskon="${Number(batch.diskon) || 0}"` +
                    ` data-ppn="${Number(batch.ppn) || 0}">` +
                    `${escapeHtml(batchOptionLabel(batch))}</option>`
                );
            });

            return options.join('');
        }

        function selectedReceiveBatchMeta(select) {
            let selected = select.find(':selected');

            return {
                id: selected.val() || '',
                batch: selected.data('batch') || '',
                expired: selected.data('expired') || '',
                qty: Number(selected.data('qty')) || 0,
                diskon: Number(selected.data('diskon')) || 0,
                ppn: Number(selected.data('ppn')) || 0,
                label: selected.text() || ''
            };
        }

        function formatReceiveExpiredDate(value) {
            const text = String(value || '').trim();
            const iso = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T\s])/.exec(text);
            if (iso) return `${iso[3]}/${iso[2]}/${iso[1]}`;

            const date = /^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$/.exec(text);
            if (date) return `${date[1].padStart(2, '0')}/${date[2].padStart(2, '0')}/${date[3]}`;

            const digits = text.replace(/\D/g, '').slice(0, 8);
            return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('/');
        }

        function maskReceiveExpiredDate(input) {
            const text = input.value;
            const cursor = input.selectionStart ?? text.length;
            const digitsBeforeCursor = text.slice(0, cursor).replace(/\D/g, '').length;
            const formatted = formatReceiveExpiredDate(text);
            input.value = formatted;

            let position = 0;
            let digits = 0;
            while (position < formatted.length && digits < digitsBeforeCursor) {
                if (/\d/.test(formatted[position])) digits++;
                position++;
            }
            input.setSelectionRange(position, position);
        }

        function setReceiveExpiredValue(input, value) {
            let picker = input[0]?._flatpickr;
            let formatted = value ? formatReceiveExpiredDate(value) : '';

            if (picker) {
                if (formatted) {
                    picker.setDate(formatted, false, 'd/m/Y');
                } else {
                    picker.clear(false);
                }
                return;
            }

            input.val(formatted);
        }

        function setReceiveBatchMode(select, preserveManualValue = false) {
            let row = select.closest('.receive-detail-row');
            let meta = selectedReceiveBatchMeta(select);
            let batchInput = row.find('input[name="no_batch[]"]');
            let expiredInput = row.find('input[name="expired_date[]"]');
            let hint = row.find('.receive-batch-mode');
            row.find('.receive-expired-calendar').prop('disabled', Boolean(meta.id));
            let rowDiscount = effectiveTieredDiscount(
                row.find('[name="diskon_1[]"]').val(),
                row.find('[name="diskon_2[]"]').val(),
                row.find('[name="diskon_3[]"]').val()
            );
            let rowTax = normalizedPercent(row.find('.receive-tax').val());

            if (meta.id) {
                batchInput.val(meta.batch).prop('readonly', true);
                setReceiveExpiredValue(expiredInput, meta.expired);
                expiredInput.prop('readonly', true);

                if (!sameDiscount(meta.diskon, rowDiscount) || !samePercent(meta.ppn, rowTax)) {
                    hint
                        .removeClass('is-manual is-existing')
                        .addClass('is-warning')
                        .text(`Diskon ${formatDecimal(rowDiscount, 0, 2)}% dan PPN ${formatDecimal(rowTax, 0, 2)}% akan dibuat batch stok terpisah dari batch existing (${formatDecimal(meta.diskon, 0, 2)}% / ${formatDecimal(meta.ppn, 0, 2)}%).`);
                    row.data('batch-mode', 'separate-price-factor');
                    return;
                }

                hint
                    .removeClass('is-manual is-warning')
                    .addClass('is-existing')
                    .text(`Batch existing diskon ${formatDecimal(meta.diskon, 0, 2)}%, PPN ${formatDecimal(meta.ppn, 0, 2)}%, stok ${formatDecimal(meta.qty, 0, 2)}${meta.expired ? ', ED ' + formatDateDisplay(meta.expired) : ''}.`);
                row.data('batch-mode', 'existing');
                return;
            }

            if (!preserveManualValue && row.data('batch-mode') !== 'manual') {
                batchInput.val('');
                setReceiveExpiredValue(expiredInput, '');
            }

            batchInput.prop('readonly', false);
            expiredInput.prop('readonly', false);
            hint
                .removeClass('is-existing is-warning')
                .addClass('is-manual')
                .text('Input manual jika batch belum tersedia.');
            row.data('batch-mode', 'manual');
        }

        function initializeReceiveBatchSelects(scope = $('#receiveDetailRows')) {
            scope.find('.receive-batch-select').each(function() {
                let select = $(this);

                if (select.data('select2')) {
                    select.select2('destroy');
                }

                if (select.find('option').length > 1) {
                    select.select2({
                        dropdownParent: $('#penerimaanModal'),
                        width: '100%',
                        minimumResultsForSearch: 5
                    });
                }

                setReceiveBatchMode(select, true);
            });
        }

        function statusMeta(status) {
            status = String(status || '').toLowerCase();

            if (status === 'posted') {
                return {
                    className: 'is-approved',
                    label: 'Posted',
                    icon: 'mdi-check-circle-outline'
                };
            }

            if (status === 'cancelled') {
                return {
                    className: 'is-rejected',
                    label: 'Dibatalkan',
                    icon: 'mdi-cancel'
                };
            }

            return {
                className: 'is-draft',
                label: 'Draft',
                icon: 'mdi-file-clock-outline'
            };
        }

        function statusBadge(status) {
            let meta = statusMeta(status);
            return `
                <span class="purchase-status ${meta.className}">
                    <i class="mdi ${meta.icon}"></i>
                    ${meta.label}
                </span>
            `;
        }

        function setProgressStep(selector, state, text) {
            let step = $(selector);
            step.removeClass('is-active is-complete is-warning');
            step.addClass(state);
            step.find('small').text(text);
        }

        function updateReceiveGuidance(hasPo, itemStats, hasInvoice) {
            let headerIcon = 'mdi-file-clock-outline';
            let headerLabel = 'Draft sebelum posting stok';

            if (!hasPo) {
                $('#receiveHeaderStatus').html(`<i class="mdi ${headerIcon}"></i> ${headerLabel}`);
                return;
            }

            if (itemStats.itemCount <= 0) {
                headerIcon = 'mdi-package-variant-closed';
                headerLabel = 'Menunggu detail barang';
            } else if (itemStats.invalidRows > 0) {
                headerIcon = 'mdi-alert-circle-outline';
                headerLabel = 'Perlu cek detail barang';
            } else if (!hasInvoice) {
                headerIcon = 'mdi-receipt-text-outline';
                headerLabel = 'Menunggu faktur';
            } else {
                headerIcon = 'mdi-check-decagram-outline';
                headerLabel = 'Siap simpan draft';
            }

            $('#receiveHeaderStatus').html(`<i class="mdi ${headerIcon}"></i> ${headerLabel}`);
        }

        function invoiceLockMessage(hasPo, itemStats) {
            if (!hasPo) {
                return 'Pilih PO approved terlebih dahulu.';
            }

            if (itemStats.itemCount <= 0) {
                return 'Isi minimal satu qty barang yang diterima.';
            }

            return 'Lengkapi batch atau expired date pada item yang diterima.';
        }

        function setInvoiceLockState(locked, message) {
            let section = $('#receiveInvoiceSection');
            section.toggleClass('is-locked', locked);
            $('#receiveInvoiceLockNotice')
                .toggleClass('d-none', !locked)
                .find('span')
                .text(message || 'Isi detail barang terlebih dahulu.');

            section
                .find('input[name="jumlah_dibayar"], .receive-payment-action')
                .prop('disabled', locked);
        }

        function isUrgentReceipt() {
            return currentReceiptPo?.jenis_pembelian === 'urgent';
        }

        function updateInvoiceRequirement() {
            let urgent = isUrgentReceipt();
            $('#receiveInvoiceNumber, #receiveInvoiceDateInput').prop('required', !urgent);
            $('label[for="receiveInvoiceNumber"]').text(urgent ? 'Nomor Faktur (opsional)' : 'Nomor Faktur');
            $('label[for="receiveInvoiceDateInput"]').text(urgent ? 'Tanggal Faktur (opsional)' : 'Tanggal Faktur');
            $('#receiveInvoiceOptionalNotice').toggleClass('d-none', !urgent);
        }

        function previewReceiptNumber() {
            let poId = $('#purchase_order_id').val() || '';
            $.get('{{ route("penerimaan.generateNoPenerimaan") }}', { purchase_order_id: poId }, function(response) {
                if (!$('#penerimaan_id').val() && String($('#purchase_order_id').val() || '') === String(poId)) {
                    $('#nomor_penerimaan').val(response);
                }
            });
        }

        function updateFormProgress(itemStats = null) {
            let hasPo = Boolean($('#purchase_order_id').val());
            let hasInvoice = isUrgentReceipt() || (Boolean($('input[name="nomor_faktur"]').val()?.trim()) &&
                Boolean($('input[name="tanggal_faktur"]').val()?.trim()));
            itemStats ??= collectReceiveStats();
            let hasValidItem = itemStats.itemCount > 0 && itemStats.invalidRows === 0;
            let itemState = '';
            let invoiceState = '';

            if (hasValidItem) {
                itemState = 'is-complete';
            } else if (itemStats.itemCount > 0) {
                itemState = 'is-warning';
            } else if (hasPo) {
                itemState = 'is-active';
            }

            if (hasValidItem && hasInvoice) {
                invoiceState = 'is-complete';
            } else if (hasValidItem) {
                invoiceState = 'is-active';
            }

            setProgressStep('#receiveStepPo', hasPo ? 'is-complete' : 'is-active', hasPo ? 'PO dipilih' :
                'Belum dipilih');
            setProgressStep('#receiveStepItems', itemState,
                hasValidItem ? `${itemStats.itemCount} item lengkap` : (itemStats.itemCount > 0 ?
                    'Lengkapi batch/expired' : (hasPo ? 'Isi qty diterima' : 'Menunggu PO')));
            setProgressStep('#receiveStepInvoice', invoiceState,
                hasInvoice && hasValidItem ? (isUrgentReceipt() ? 'Faktur opsional' : 'Faktur siap') :
                    (hasValidItem ? 'Siap diisi' : 'Menunggu detail'));

            setInvoiceLockState(!hasValidItem, invoiceLockMessage(hasPo, itemStats));
            let canUseCompensation = hasValidItem && supplierCompensationAvailable > 0;
            $('#applySupplierCompensation').prop('disabled', !canUseCompensation);
            $('#supplierCompensationDiscount').prop(
                'disabled',
                !canUseCompensation || !$('#applySupplierCompensation').is(':checked')
            );
            updateReceiveGuidance(hasPo, itemStats, hasInvoice);

            $('#submitPenerimaanForm')
                .toggleClass('btn-primary', hasValidItem && hasInvoice)
                .toggleClass('btn-outline-primary', !(hasValidItem && hasInvoice));
        }

        function resetPenerimaanForm(generateNumber = true) {
            let form = $('#penerimaanForm');
            form.trigger('reset');
            receiveDateControl.setDate(moment().format('DD-MM-YYYY'), false);
            invoiceDateControl.setDate(moment().format('DD-MM-YYYY'), false);
            invoiceDueDateControl.clear(false);
            receiptDirty = false;
            receiptAllowClose = false;
            currentReceiptPo = null;
            updateInvoiceRequirement();
            receiveRowFilter = 'all';
            $('#receiveRowFilter').val('all');
            $('#receiveSaveStatus').removeClass('is-dirty is-saving is-saved is-error')
                .text('Belum ada perubahan');
            paymentPreset = 'none';
            currentPoAdditionalCost = 0;
            currentPoTotalQty = 0;
            receiptInvoiceMode = '';
            $('#receiveInvoiceModeNotice, #submitPenerimaanNextInvoice').addClass('d-none');
            $('#penerimaan_id').val('');
            $('#purchase_order_revision').val(0);
            $('#receivePoRevisionNotice').addClass('d-none');
            $('#purchase_order_id, #receive_selected_po').val('');
            $('#receive_supplier').val('');
            hideSupplierCompensationAlert();
            $('#receivePoSummary').addClass('d-none');
            $('#receiveInvoiceHistory').addClass('d-none');
            $('#receiveInvoiceHistoryList').empty();
            $('#receiveInvoiceHistoryCount').text('0 faktur');
            $('#receiveInvoiceHistoryEmpty').removeClass('d-none');
            $('#receiveDetailRows .receive-batch-select.select2-hidden-accessible').select2('destroy');
            $('#receiveDetailRows .receive-expired-date').each(function() { this._flatpickr?.destroy(); });
            $('#receiveDetailRows').empty();
            updateReceiveItemSearch();
            $('#receiveDetailEditor').addClass('d-none');
            $('#receiveDetailEmpty').removeClass('d-none');
            $('#receiveDetailLiveSummary').addClass('d-none');
            $('#receiveLineCount, #receiveModalItemCount, #receiveModalQtyCount').text('0');
            $('#receiveReadyRows, #receiveWarningRows').text('0 item');
            $('#receiveLiveQty').text('0');
            $('#receiveLiveValue').text(formatRupiah(0));
            $('#summaryItemPo, #summaryOutstandingQty, #summaryFilledQty').text('0');
            $('#summaryReceivePercent').text('0%');
            $('#summaryReceiveMeter').css('width', '0%');
            $('#receiveGrandTotal').text(formatRupiah(0));
            $('#receivePoSummary, #receiveInvoiceSection').removeClass('is-mobile-details-open');
            $('.receive-mobile-section-toggle')
                .attr('aria-expanded', 'false')
                .find('i')
                .removeClass('mdi-chevron-up')
                .addClass('mdi-chevron-down');
            ['subtotal', 'diskon', 'pajak', 'biaya_lain', 'supplier_compensation_discount', 'total_faktur', 'jumlah_dibayar', 'sisa_hutang'].forEach(function(field) {
                setMoneyInput(field, 0);
            });
            $('input[name="tanggal_faktur"]').val(moment().format('DD-MM-YYYY'));
            $('input[name="tanggal_jatuh_tempo"]').val('');
            $('input[name="status_pembayaran"]').val('belum_dibayar');
            updateInvoicePaymentUi(0, 0, 0, 'belum_dibayar');
            $('#penerimaanModalLabel').text('Form Penerimaan Barang');
            $('#submitPenerimaanForm').html('<i class="mdi mdi-content-save-outline"></i> Simpan Draft');
            form.find('.is-invalid').removeClass('is-invalid');
            form.find('.invalid-feedback').remove();
            updateFormProgress();

            if (generateNumber) {
                previewReceiptNumber();
            }
        }

        $('#penerimaanModal').on('show.bs.modal', function() {
            if (!editMode) {
                resetPenerimaanForm();
                if (pendingReceiptPo) {
                    receiptInvoiceMode = pendingInvoiceMode;
                    pendingInvoiceMode = '';
                    applyPurchaseOrder(pendingReceiptPo);
                    renderPoDetails(pendingReceiptPo);
                    $('#receiveInvoiceModeNotice').removeClass('d-none').text(receiptInvoiceMode === 'none'
                        ? 'Tanpa Faktur: seluruh sisa qty pembelian sudah terisi. Periksa qty dan batch sebelum menyimpan. Nomor dan tanggal faktur boleh dikosongkan.'
                        : receiptInvoiceMode === 'split'
                        ? 'Pecah Faktur: isi hanya barang dan qty pada faktur ini. Qty 0 tidak disimpan. Sisa PO tersedia untuk faktur berikutnya; setiap faktur memiliki batch, pembayaran, dan posting sendiri.'
                        : 'Satu faktur: seluruh sisa qty PO sudah terisi. Periksa qty, batch, dan rincian faktur sebelum menyimpan.');
                    $('#submitPenerimaanNextInvoice').toggleClass('d-none', receiptInvoiceMode !== 'split');
                    pendingReceiptPo = null;
                }
            }
        });

        $('#penerimaanModal').on('hide.bs.modal', function(event) {
            if (receiptSaving) {
                event.preventDefault();
                return;
            }
            if (receiptDirty && !receiptAllowClose) {
                event.preventDefault();
                let discardChanges = false;
                Swal.fire({
                    target: '#penerimaanModal',
                    icon: 'warning', title: 'Isian belum disimpan',
                    text: 'Simpan draft agar perubahan qty, batch, dan faktur tidak hilang.',
                    showCancelButton: true,
                    confirmButtonText: 'Lanjut mengisi', cancelButtonText: 'Tutup tanpa menyimpan',
                    didClose: function() {
                        if (!discardChanges) return;
                        // Let SweetAlert finish its animation and release the page scroll lock first.
                        receiptAllowClose = true;
                        receiptDirty = false;
                        $('#penerimaanModal').modal('hide');
                    }
                }).then(function(result) {
                    discardChanges = result.dismiss === Swal.DismissReason.cancel;
                });
            }
        });

        function markReceiptDirty() {
            if (!$('#purchase_order_id').val() || receiptSaving) return;
            receiptDirty = true;
            $('#receiveSaveStatus').removeClass('is-dirty is-saving is-saved is-error')
                .addClass('is-dirty').text('Ada perubahan yang belum disimpan');
        }

        $('#penerimaanForm').on('input change', '[name], #applySupplierCompensation', markReceiptDirty);
        window.addEventListener('beforeunload', function(event) {
            if (!receiptDirty && !receiptSaving) return;
            event.preventDefault();
            event.returnValue = '';
        });

        $('#penerimaanModal').on('hidden.bs.modal', function() {
            editMode = false;
            $('#receivePoSummary, #receiveInvoiceSection').removeClass('is-mobile-details-open');
            $('.receive-mobile-section-toggle')
                .attr('aria-expanded', 'false')
                .find('i')
                .removeClass('mdi-chevron-up')
                .addClass('mdi-chevron-down');
        });

        function applyPurchaseOrder(po) {
            currentReceiptPo = po;
            $('#purchase_order_id').val(po.id);
            $('#purchase_order_revision').val(po.revision || 0);
            $('#receive_selected_po').val(po.no_po || '-');
            updateInvoiceRequirement();
            if (!$('#penerimaan_id').val()) {
                if (isUrgentReceipt()) invoiceDateControl.clear(false);
                previewReceiptNumber();
            }
            renderPoSummary(po);
            renderReceivedInvoices(po.received_invoices || []);
        }

        function setReceivedInvoiceHistoryOpen(isOpen) {
            $('#receiveInvoiceHistoryBody').toggleClass('d-none', !isOpen);
            let button = $('#receiveInvoiceHistoryToggle');
            button.attr('aria-expanded', isOpen ? 'true' : 'false')
                .attr('aria-label', `${isOpen ? 'Tutup' : 'Buka'} riwayat barang diterima di faktur terpisah`);
            button.find('span').text(isOpen ? 'Tutup' : 'Buka');
            button.find('i')
                .toggleClass('mdi-chevron-up', isOpen)
                .toggleClass('mdi-chevron-down', !isOpen);
        }

        $('#receiveInvoiceHistoryToggle').on('click', function() {
            setReceivedInvoiceHistoryOpen($(this).attr('aria-expanded') !== 'true');
        });

        function renderReceivedInvoices(invoices) {
            setReceivedInvoiceHistoryOpen(!window.matchMedia('(max-width: 767.98px)').matches);
            $('#receiveInvoiceHistory').removeClass('d-none');
            $('#receiveInvoiceHistoryCount').text(`${invoices.length.toLocaleString('id-ID')} faktur`);
            $('#receiveInvoiceHistoryEmpty').toggleClass('d-none', invoices.length > 0);
            $('#receiveInvoiceHistoryList').html(invoices.map(invoice => `
                <article class="receive-history-card">
                    <div class="receive-history-card-header">
                        <div class="receive-history-reference">
                            <strong>Faktur ${escapeHtml(invoice.nomor_faktur || '-')}</strong>
                            <small>${escapeHtml(invoice.nomor_penerimaan || '-')} · Tanggal faktur ${escapeHtml(formatDateDisplay(invoice.tanggal_faktur))} · Diterima ${escapeHtml(formatDateDisplay(invoice.tanggal_penerimaan))}</small>
                        </div>
                        <div class="receive-history-status">
                            ${statusBadge(invoice.status)}
                            <small>${invoice.status === 'posted' ? 'Sudah masuk stok' : 'Belum masuk stok'}</small>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table receive-history-table receive-mobile-card-table align-middle mb-0">
                            <thead>
                                <tr><th scope="col">Barang</th><th scope="col">Qty Diterima</th><th scope="col">No Batch</th><th scope="col">Expired Date</th></tr>
                            </thead>
                            <tbody>${(invoice.details || []).map(item => `
                                <tr>
                                    <td data-mobile-label="Barang"><strong>${escapeHtml(item.nama_obat || '-')}</strong><small>${escapeHtml(item.kode_obat || '-')}</small></td>
                                    <td data-mobile-label="Qty Diterima">${formatDecimal(item.qty_diterima)} ${escapeHtml(item.satuan || '-')}</td>
                                    <td data-mobile-label="No Batch">${escapeHtml(item.no_batch || '-')}</td>
                                    <td data-mobile-label="Expired Date">${escapeHtml(formatDateDisplay(item.expired_date))}</td>
                                </tr>
                            `).join('')}</tbody>
                        </table>
                    </div>
                </article>
            `).join(''));
        }

        function pickerSearchTokens(query) {
            return String(query || '').toLocaleLowerCase('id-ID').replace(/"/g, '').split(/\s+/).filter(Boolean);
        }

        function pickerMedicineSearchText(po) {
            return (po.medicines || []).map(medicine => `${medicine.nama_obat} ${medicine.kode_obat}`).join(' ');
        }

        function pickerMedicineMatches(po) {
            return pickerMedicineId ? (po.medicines || []).filter(medicine =>
                String(medicine.id) === pickerMedicineId) : [];
        }

        function updatePickerMedicineOptions(orders) {
            pickerMedicines = new Map();
            orders.forEach(po => (po.medicines || []).forEach(medicine => {
                pickerMedicines.set(String(medicine.id), medicine);
            }));
            let select = $('#receivePoPickerSearch').empty().append(new Option('', ''));
            [...pickerMedicines.values()]
                .sort((left, right) => `${left.nama_obat} ${left.kode_obat}`.localeCompare(`${right.nama_obat} ${right.kode_obat}`, 'id-ID'))
                .forEach(medicine => select.append(new Option(`${medicine.nama_obat} (${medicine.kode_obat})`, String(medicine.id))));
            select.val(pickerMedicines.has(pickerMedicineId) ? pickerMedicineId : null).trigger('change');
        }

        function highlightPickerText(value, query) {
            let tokens = pickerSearchTokens(query).map(token => token.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
            if (!tokens.length) return escapeHtml(value);
            return String(value ?? '-').split(new RegExp(`(${tokens.join('|')})`, 'gi'))
                .map((part, index) => index % 2 ? `<mark>${escapeHtml(part)}</mark>` : escapeHtml(part)).join('');
        }

        function renderPickerMedicines(po, query) {
            let medicines = po.medicines || [];
            let matches = pickerMedicineMatches(po);
            let source = matches.length ? matches : medicines;
            let visible = source.slice(0, matches.length ? 3 : 2);
            let preview = visible.map(medicine => `
                <span class="receive-po-picker-medicine ${matches.length ? 'is-match' : ''}">
                    <strong>${highlightPickerText(medicine.nama_obat, query)}</strong>
                    <small>${highlightPickerText(medicine.kode_obat, query)} &middot; Sisa ${formatDecimal(medicine.outstanding_qty)} ${escapeHtml(medicine.satuan)}</small>
                </span>`).join('');
            return `
                <div class="receive-po-picker-item-meta"><strong>${formatDecimal(po.item_count)} item</strong>
                    <span>Sisa ${formatDecimal(po.outstanding_qty)} qty</span>
                    ${matches.length ? '<span class="receive-po-picker-match-label"><i class="mdi mdi-pill"></i> Obat ditemukan</span>' : ''}
                </div>
                <div class="receive-po-picker-medicines">${preview}</div>
                ${source.length > visible.length ? `<small class="receive-po-picker-more">+${source.length - visible.length} obat ${matches.length ? 'cocok lainnya' : 'lainnya'} &middot; lihat detail</small>` : ''}`;
        }

        function updatePickerResults(table) {
            let rows = table.rows({ search: 'applied' }).data().toArray();
            let filters = [];
            if (pickerOrderQuery) filters.push(`Pencarian "${pickerOrderQuery}"`);
            if (pickerMedicineId) filters.push(`Memuat obat "${pickerQuery}"`);
            $('#receivePoPickerResultCount').text(filters.length
                ? `${formatDecimal(rows.length)} PO sesuai pencarian`
                : `${formatDecimal(rows.length)} pembelian tersedia`);
            $('#receivePoPickerResultHint').text(filters.length
                ? filters.join(' · ')
                : 'Pilih satu PO untuk melanjutkan.');
        }

        function updatePickerOverview(orders) {
            $('#receivePickerOrderCount').text(formatDecimal(orders.length));
            $('#receivePickerOutstandingCount').text(formatDecimal(orders.reduce((total, po) => total + Number(po.outstanding_qty || 0), 0)));
            $('#receivePickerEstimatedValue').text(formatRupiah(orders.reduce((total, po) => total + Number(po.total_estimasi || 0), 0)));
        }

        $('#receivePoPickerSearch').select2({
            dropdownParent: $('#receivePoPickerModal'),
            width: '100%',
            placeholder: 'Cari / pilih nama atau kode obat...',
            allowClear: true,
            language: {
                noResults: () => 'Obat tidak ditemukan di PO tersedia.',
                searching: () => 'Mencari obat...'
            }
        });

        $.fn.dataTable.ext.search.push(function(settings, searchData, dataIndex, row) {
            if (settings.nTable.id !== 'receivePoPickerTable' || !pickerMedicineId) return true;
            return pickerMedicineMatches(row).length > 0;
        });

        let pickerTable = null;
        pickerTable = $('#receivePoPickerTable').DataTable({
            data: [],
            autoWidth: false,
            pageLength: 10,
            dom: 'rtip',
            order: [[2, 'desc']],
            columns: [
                { data: 'no_po', render: (value, type, row) => type === 'display' ? `
                    <div class="receive-po-picker-reference"><span><i class="mdi mdi-file-document-outline"></i></span>
                        <strong>${highlightPickerText(value, pickerOrderQuery)}</strong></div>
                    <div class="receive-po-picker-badges">
                        ${row.jenis_pembelian === 'urgent' ? '<span class="receive-po-picker-urgent"><i class="mdi mdi-lightning-bolt-outline" aria-hidden="true"></i> Pembelian Mendesak</span>' : ''}
                        <span class="receive-po-picker-approved"><i class="mdi mdi-check-circle-outline"></i> ${row.status === 'diterima_sebagian' ? 'Diterima sebagian' : 'Disetujui'}</span>
                    </div>` : value },
                { data: 'supplier', render: (value, type, row) => type === 'display'
                    ? `<strong class="receive-po-picker-supplier">${highlightPickerText(value, pickerOrderQuery)}</strong>
                        <small class="receive-po-picker-branch"><i class="mdi mdi-map-marker-outline"></i> ${highlightPickerText(row.branch, pickerOrderQuery)}</small>`
                    : `${value} ${row.branch}` },
                { data: 'tanggal_po', render: (value, type) => type === 'display'
                    ? highlightPickerText(formatDateDisplay(value), pickerOrderQuery)
                    : type === 'filter' ? `${value} ${formatDateDisplay(value)}` : value },
                { data: 'outstanding_qty', render: (value, type, row) => type === 'display'
                    ? renderPickerMedicines(row, `${pickerOrderQuery} ${pickerQuery}`) : type === 'filter' ? pickerMedicineSearchText(row) : value },
                { data: 'total_estimasi', render: (value, type) => type === 'display'
                    ? `<strong class="receive-po-picker-value">${formatRupiah(value)}</strong>` : value },
                { data: 'id', orderable: false, searchable: false, render: () => `
                    <div class="receive-po-picker-row-actions">
                        <button type="button" class="btn btn-sm btn-outline-secondary receive-po-picker-action" data-action="detail">
                            <i class="mdi mdi-eye-outline"></i> Detail
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary receive-po-picker-action" data-action="select" aria-pressed="false">
                            <i class="mdi mdi-check-circle-outline"></i> Pilih
                        </button>
                    </div>` }
            ],
            columnDefs: [{
                targets: '_all',
                createdCell: function(cell, value, row, rowIndex, columnIndex) {
                    $(cell).attr('data-label', ['Pembelian', 'Supplier / Cabang', 'Tanggal PO', 'Obat & Sisa Qty', 'Total Estimasi', 'Aksi'][columnIndex]);
                }
            }],
            language: {
                emptyTable: '<div class="receive-po-picker-empty"><i class="mdi mdi-file-check-outline"></i><strong>Belum ada PO siap diterima</strong><span>Pembelian disetujui yang masih bersisa akan tampil di sini.</span></div>',
                zeroRecords: '<div class="receive-po-picker-empty"><i class="mdi mdi-magnify"></i><strong>PO belum ditemukan</strong><span>Ubah kata pencarian atau hapus filter obat untuk melihat PO lainnya.</span></div>',
                info: 'Menampilkan _START_–_END_ dari _TOTAL_ pembelian',
                infoEmpty: 'Tidak ada pembelian',
                infoFiltered: '(dari _MAX_ pembelian)',
                paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
            },
            drawCallback: function() {
                updatePickerSelection();
                updatePickerResults(this.api());
            }
        });

        function showPickerMessage(message, isError = false) {
            $('#receivePoPickerMessage').text(message)
                .toggleClass('d-none', !message)
                .toggleClass('alert-danger', isError)
                .toggleClass('alert-info', !isError);
        }

        function updatePickerSelection() {
            let canReceiveWithoutInvoice = pickerSelection?.jenis_pembelian === 'urgent';
            if (pickerInvoiceMode === 'none' && !canReceiveWithoutInvoice) pickerInvoiceMode = '';
            $('#receiveInvoiceNoneOption').toggleClass('d-none', !canReceiveWithoutInvoice);
            $('.receive-invoice-option-grid').toggleClass('has-no-invoice', canReceiveWithoutInvoice);
            $('#receivePoPickerSelection').text(pickerSelection
                ? `${pickerSelection.no_po} · ${pickerSelection.supplier}`
                : 'Belum ada pembelian dipilih');
            $('#receivePoPickerSelectionPanel').toggleClass('has-selection', Boolean(pickerSelection));
            $('#receivePoPickerSelectionPanel .receive-po-picker-selection-icon i')
                .toggleClass('mdi-file-document-outline', !pickerSelection)
                .toggleClass('mdi-check-circle-outline', Boolean(pickerSelection));
            $('#receivePoPickerInvoiceOptions').toggleClass('d-none', !pickerSelection);
            $('#receivePoPickerInvoiceHint').text(pickerSelection
                ? `Pilih cara pencatatan faktur untuk ${pickerSelection.no_po}.`
                : 'Pilih cara pencatatan faktur untuk PO terpilih.');
            $('input[name="receive_invoice_mode"]').prop('disabled', pickerBusy || !pickerSelection)
                .each(function() {
                    $(this).prop('disabled', pickerBusy || !pickerSelection || (this.value === 'none' && !canReceiveWithoutInvoice))
                        .prop('checked', this.value === pickerInvoiceMode);
                });
            $('.receive-invoice-option').each(function() {
                $(this).toggleClass('is-selected', $(this).find('input').is(':checked'));
            });
            $('#receivePoPickerCreate').prop('disabled', pickerBusy || !pickerSelection || !pickerInvoiceMode);
            $('#receivePoPickerOrderSearch, #receivePoPickerClearSearch').prop('disabled', pickerBusy);
            $('#receivePoPickerSearch').prop('disabled', pickerBusy || !pickerMedicines.size);
            $('#receivePoPickerRefresh, .receive-po-picker-action').prop('disabled', pickerBusy);
            $('#receivePoPickerSelectDetail').prop('disabled', pickerBusy || !pickerDetail?.can_create_receipt);
            $('#receivePoPickerTable tbody tr').each(function() {
                let row = pickerTable?.row(this).data();
                let selected = Boolean(row && pickerSelection && Number(row.id) === Number(pickerSelection.id));
                $(this).toggleClass('is-selected', selected)
                    .find('[data-action="select"]').attr('aria-pressed', String(selected))
                    .toggleClass('btn-primary', selected).toggleClass('btn-outline-primary', !selected)
                    .html(`<i class="mdi mdi-check-circle-outline"></i> ${selected ? 'Dipilih' : 'Pilih'}`);
            });
        }

        function selectPickerPurchaseOrder(po) {
            if (Number(pickerSelection?.id) !== Number(po.id)) {
                pickerInvoiceMode = '';
            }
            pickerSelection = po;
            updatePickerSelection();
            document.getElementById('receivePoPickerInvoiceOptions')?.scrollIntoView({
                behavior: 'smooth', block: 'nearest'
            });
        }

        $('input[name="receive_invoice_mode"]').on('change', function() {
            pickerInvoiceMode = this.value;
            updatePickerSelection();
        });

        function showPickerList() {
            $('#receivePoPickerDetail').addClass('d-none');
            $('#receivePoPickerList').removeClass('d-none');
            $('#receivePickerStepList').addClass('is-active');
            $('#receivePickerStepDetail').removeClass('is-active');
            pickerTable.columns.adjust();
        }

        function loadPickerOrders() {
            pickerListRequest?.abort();
            pickerDetailRequest?.abort();
            pickerSelection = null;
            pickerInvoiceMode = '';
            pickerDetail = null;
            pickerBusy = true;
            $('#receivePoPickerSearch').select2('close');
            showPickerList();
            pickerTable.clear().draw();
            updatePickerOverview([]);
            $('.receive-po-picker-overview').addClass('is-loading');
            showPickerMessage('Memuat pembelian disetujui...');
            updatePickerSelection();
            pickerListRequest = $.get('{{ route("penerimaan.approvedPo") }}').done(function(orders) {
                pickerBusy = false;
                updatePickerOverview(orders || []);
                $('.receive-po-picker-overview').removeClass('is-loading');
                pickerTable.rows.add(orders || []);
                updatePickerMedicineOptions(orders || []);
                showPickerMessage('');
                updatePickerSelection();
            }).fail(function(xhr) {
                if (xhr.statusText === 'abort') return;
                pickerBusy = false;
                updatePickerMedicineOptions([]);
                $('.receive-po-picker-overview').removeClass('is-loading');
                showPickerMessage('Pembelian gagal dimuat. Klik muat ulang untuk mencoba kembali.', true);
                updatePickerSelection();
            });
        }

        $('#receivePoPickerModal').on('show.bs.modal', function() {
            $('#receivePoPickerOrderSearch').val('').trigger('input');
            $('#receivePoPickerSearch').val(null).trigger('change');
            loadPickerOrders();
        }).on('shown.bs.modal', function() {
            pickerTable.columns.adjust();
            if (!window.matchMedia('(max-width: 767.98px)').matches) {
                $('#receivePoPickerOrderSearch').trigger('focus');
            }
        }).on('hidden.bs.modal', function() {
            $('#receivePoPickerSearch').select2('close');
            pickerListRequest?.abort();
            pickerDetailRequest?.abort();
            pickerCreateRequest?.abort();
        });

        $('#receivePoPickerOrderSearch').on('input', function() {
            pickerOrderQuery = this.value.trim();
            $('#receivePoPickerClearSearch').toggleClass('d-none', !this.value);
            pickerTable.search(pickerOrderQuery, false, true, true).rows().invalidate('data').draw();
        });
        $('#receivePoPickerClearSearch').on('click', function() {
            $('#receivePoPickerOrderSearch').val('').trigger('input').trigger('focus');
        });
        $('#receivePoPickerSearch').on('change', function() {
            pickerMedicineId = this.value || '';
            pickerQuery = pickerMedicines.get(pickerMedicineId)?.nama_obat || '';
            pickerTable.search(pickerOrderQuery, false, true, true).rows().invalidate('data').draw();
        });
        $('#receivePoPickerRefresh').on('click', loadPickerOrders);
        $('#receivePoPickerBack').on('click', showPickerList);
        $('#receivePoPickerSelectDetail').on('click', function() {
            if (!pickerDetail?.can_create_receipt || pickerBusy) return;
            selectPickerPurchaseOrder(pickerDetail);
        });

        $('#receivePoPickerTable').on('click', '.receive-po-picker-action', function() {
            if (pickerBusy) return;
            let po = pickerTable.row($(this).closest('tr')).data();
            if ($(this).data('action') === 'select') {
                selectPickerPurchaseOrder(po);
                return;
            }
            pickerDetailRequest?.abort();
            pickerBusy = true;
            updatePickerSelection();
            showPickerMessage('Memuat detail pembelian...');
            pickerDetailRequest = $.get('{{ route("penerimaan.purchaseOrderDetail", ":id") }}'.replace(':id', po.id))
                .done(function(detail) {
                    pickerDetail = detail;
                    $('#receivePickerDetailNumber').text(detail.no_po || '-');
                    $('#receivePickerDetailUrgent').toggleClass('d-none', detail.jenis_pembelian !== 'urgent');
                    $('#receivePickerDetailSupplier').text(detail.supplier || '-');
                    $('#receivePickerDetailBranch').text(detail.branch || '-');
                    $('#receivePickerDetailDate').text(formatDateDisplay(detail.tanggal_po));
                    $('#receivePickerDetailInsurance').text(formatRupiah(detail.biaya_asuransi));
                    $('#receivePickerDetailShipping').text(formatRupiah(detail.biaya_pengiriman));
                    $('#receivePickerDetailTotal').text(formatRupiah(detail.total_estimasi));
                    $('#receivePickerDetailNotes').text(detail.catatan || '-');
                    $('#receivePickerDetailRows').html((detail.details || []).map(item => `
                        <tr>
                            <td data-mobile-label="Obat"><strong>${highlightPickerText(item.nama_obat, `${pickerOrderQuery} ${pickerQuery}`)}</strong><small class="d-block text-muted">${highlightPickerText(item.kode_obat, `${pickerOrderQuery} ${pickerQuery}`)}</small></td>
                            <td data-mobile-label="Satuan">${escapeHtml(item.satuan)}</td>
                            <td data-mobile-label="Qty Pembelian">${formatDecimal(item.qty_po)}</td>
                            <td data-mobile-label="Qty dalam Penerimaan">${formatDecimal(item.received_qty)}</td>
                            <td data-mobile-label="Sisa Qty">${formatDecimal(item.outstanding_qty)}</td>
                            <td data-mobile-label="Harga Estimasi">${formatRupiah(item.harga_estimasi)}</td>
                            <td data-mobile-label="Diskon 1 / 2 / 3">${formatDecimal(item.diskon_1)}% / ${formatDecimal(item.diskon_2)}% / ${formatDecimal(item.diskon_3)}%</td>
                            <td data-mobile-label="PPN">${formatDecimal(item.ppn)}%</td>
                        </tr>`).join(''));
                    $('#receivePoPickerList').addClass('d-none');
                    $('#receivePoPickerDetail').removeClass('d-none');
                    $('#receivePickerStepList').removeClass('is-active');
                    $('#receivePickerStepDetail').addClass('is-active');
                    showPickerMessage(detail.can_create_receipt ? ''
                        : 'Pembelian ini sudah berubah atau tidak lagi tersedia. Muat ulang daftar pembelian.', !detail.can_create_receipt);
                }).fail(function(xhr) {
                    if (xhr.statusText === 'abort') return;
                    showPickerMessage(xhr.responseJSON?.message || 'Detail pembelian gagal dimuat. Silakan coba kembali.', true);
                }).always(function() {
                    pickerBusy = false;
                    updatePickerSelection();
                });
        });

        $('#receivePoPickerCreate').on('click', function() {
            if (!pickerSelection || !pickerInvoiceMode || pickerBusy) return;
            pickerDetailRequest?.abort();
            pickerBusy = true;
            updatePickerSelection();
            showPickerMessage('Menyiapkan form penerimaan...');
            pickerCreateRequest = $.get('{{ route("penerimaan.purchaseOrderDetail", ":id") }}'.replace(':id', pickerSelection.id))
                .done(function(po) {
                    if (!po.can_create_receipt) {
                        pickerSelection = null;
                        showPickerMessage('Pembelian ini sudah berubah atau tidak lagi tersedia. Muat ulang daftar pembelian.', true);
                        return;
                    }
                    if (pickerInvoiceMode === 'none' && po.jenis_pembelian !== 'urgent') {
                        pickerSelection = po;
                        showPickerMessage('Jenis pembelian sudah berubah. Pilih kembali cara pencatatan faktur.', true);
                        return;
                    }
                    pendingReceiptPo = po;
                    pendingInvoiceMode = pickerInvoiceMode;
                    editMode = false;
                    $('#receivePoPickerModal').one('hidden.bs.modal', function() {
                        $('#penerimaanModal').modal('show');
                    }).modal('hide');
                }).fail(function(xhr) {
                    if (xhr.statusText === 'abort') return;
                    showPickerMessage(xhr.responseJSON?.message || 'Form penerimaan gagal disiapkan. Silakan coba kembali.', true);
                }).always(function() {
                    pickerBusy = false;
                    updatePickerSelection();
                });
        });

        function renderPoSummary(po) {
            currentPoAdditionalCost = Number(po.total_biaya_tambahan || 0);
            currentPoTotalQty = Number(po.total_qty_po || 0);
            $('#receivePoSummary').removeClass('d-none');
            $('#summaryNoPo').text(po.no_po || '-');
            $('#summaryTanggalPo').text(formatDateDisplay(po.tanggal_po));
            $('#summaryBranch').text(po.branch || '-');
            $('#summaryTotalEstimasi').text(formatRupiah(po.total_estimasi));
            $('#receive_supplier').val(po.supplier || '-');
            $('#summaryItemPo').text(Number(po.details?.length || 0).toLocaleString('id-ID'));
            let outstanding = (po.details || []).reduce(function(total, item) {
                return total + (Number(item.outstanding_qty) || 0);
            }, 0);
            $('#summaryOutstandingQty').text(outstanding.toLocaleString('id-ID'));
            $('#summaryFilledQty').text('0');
            $('#summaryReceivePercent').text('0%');
            $('#summaryReceiveMeter').css('width', '0%');
            renderSupplierCompensationAlert(po.supplier_compensation_alert || {});
            updateFormProgress();
        }

        function hideSupplierCompensationAlert() {
            supplierCompensationAvailable = 0;
            $('#supplierCompensationAlert').addClass('d-none').removeClass('is-overdue');
            $('#supplierCompensationRows').empty();
            $('#supplierCompensationReturnCount, #supplierCompensationOverdue').text('0');
            $('#supplierCompensationOutstanding').text(formatRupiah(0));
            $('#supplierCompensationMore').addClass('d-none').text('');
            $('#supplierCompensationApplyPanel').addClass('d-none');
            $('#applySupplierCompensation').prop('checked', false);
            $('#supplierCompensationDiscount').prop('disabled', true);
            setMoneyInput('supplier_compensation_discount', 0);
            $('#supplierCompensationAvailable, #supplierCompensationMax').text(formatRupiah(0));
        }

        function supplierCompensationStatus(status) {
            const statuses = {
                waiting: {
                    label: 'Menunggu',
                    className: 'is-waiting',
                    icon: 'mdi-clock-alert-outline'
                },
                partial: {
                    label: 'Diganti sebagian',
                    className: 'is-partial',
                    icon: 'mdi-progress-clock'
                },
                overdue: {
                    label: 'Jatuh tempo',
                    className: 'is-overdue',
                    icon: 'mdi-alert-circle-outline'
                }
            };

            return statuses[String(status || '').toLowerCase()] || statuses.waiting;
        }

        function renderSupplierCompensationAlert(alert) {
            hideSupplierCompensationAlert();

            if (!alert.has_outstanding || !Array.isArray(alert.returns) || !alert.returns.length) {
                return;
            }

            let returnCount = Number(alert.return_count || alert.returns.length);
            let overdueCount = Number(alert.overdue_count || 0);
            supplierCompensationAvailable = Number(alert.outstanding_value || 0);
            let rows = alert.returns.map(function(item) {
                let status = supplierCompensationStatus(item.status);
                let dueDate = item.due_date ? formatDateDisplay(item.due_date) : 'Belum ditentukan';
                let notes = item.notes
                    ? `<small class="d-block text-muted">${escapeHtml(item.notes)}</small>`
                    : '';

                return `
                    <tr>
                        <td data-mobile-label="Nomor Retur">
                            <strong>${escapeHtml(item.nomor_retur || '-')}</strong>
                            ${notes}
                        </td>
                        <td data-mobile-label="Branch">${escapeHtml(item.branch || '-')}</td>
                        <td data-mobile-label="Tanggal / Batas">
                            <strong>${formatDateDisplay(item.tanggal_retur)}</strong>
                            <small class="d-block ${item.status === 'overdue' ? 'text-danger' : 'text-muted'}">Batas ${escapeHtml(dueDate)}</small>
                        </td>
                        <td data-mobile-label="Status">
                            <span class="supplier-compensation-status ${status.className}">
                                <i class="mdi ${status.icon}"></i> ${status.label}
                            </span>
                        </td>
                        <td data-mobile-label="Sudah Diganti">
                            <strong>${formatRupiah(item.received_value)}</strong>
                            <small class="d-block text-muted">dari ${formatRupiah(item.expected_value)}</small>
                        </td>
                        <td data-mobile-label="Sisa"><strong class="text-danger">${formatRupiah(item.outstanding_value)}</strong></td>
                    </tr>
                `;
            }).join('');

            $('#supplierCompensationRows').html(rows);
            $('#supplierCompensationReturnCount').text(returnCount.toLocaleString('id-ID'));
            $('#supplierCompensationOutstanding').text(formatRupiah(alert.outstanding_value));
            $('#supplierCompensationOverdue').text(overdueCount.toLocaleString('id-ID'));
            $('#supplierCompensationAlert')
                .removeClass('d-none')
                .toggleClass('is-overdue', overdueCount > 0);
            $('#supplierCompensationApplyPanel').removeClass('d-none');
            $('#supplierCompensationAvailable').text(formatRupiah(supplierCompensationAvailable));

            let hiddenCount = Math.max(0, returnCount - alert.returns.length);
            $('#supplierCompensationMore')
                .toggleClass('d-none', hiddenCount === 0)
                .text(hiddenCount > 0 ? `Masih ada ${hiddenCount.toLocaleString('id-ID')} retur lain. Buka halaman Retur Pembelian untuk melihat semuanya.` : '');
        }

        function detailRowTemplate(item, existing = null) {
            let maxQty = Number(item.outstanding_qty || 0);
            let qtyValue = existing ? Number(existing.qty_diterima || 0) : ['single', 'none'].includes(receiptInvoiceMode) ? maxQty : 0;
            let harga = existing ? Number(existing.harga_beli || 0) : Number(item.harga_estimasi || 0);
            let diskon1 = normalizedDiscount(existing?.diskon_1 ?? existing?.diskon ?? item.diskon_1 ?? 0);
            let diskon2 = normalizedDiscount(existing?.diskon_2 ?? item.diskon_2 ?? 0);
            let diskon3 = normalizedDiscount(existing?.diskon_3 ?? item.diskon_3 ?? 0);
            let diskon = effectiveTieredDiscount(diskon1, diskon2, diskon3);
            let ppn = existing ? Number(existing.ppn || 0) : Number(item.ppn ?? 11);
            let batch = existing ? (existing.no_batch || '') : '';
            let expired = existing && existing.expired_date ? formatReceiveExpiredDate(existing.expired_date) : '';
            let selectedBatchId = existing ? (existing.stok_batch_id || '') : '';
            let batchOptions = Array.isArray(item.batch_options) ? [...item.batch_options] : [];
            let conversion = Number(item.konversi || existing?.konversi_satuan || 1) || 1;
            let stockUnit = item.satuan_stok || existing?.satuan_stok || 'satuan stok';
            let unitChanged = existing && (Number(existing.konversi_satuan || 1) !== conversion
                || (existing.satuan_beli && existing.satuan_beli !== item.satuan));
            let conversionHint = conversion > 1
                ? `<small class="d-block text-muted receive-qty-note receive-conversion-hint">${conversionText(qtyValue, conversion, item.satuan, stockUnit)}</small>`
                : '';
            if (unitChanged) {
                conversionHint += `<small class="d-block text-warning receive-qty-note">Satuan PO berubah. Qty dan harga sebelumnya per ${escapeHtml(existing.satuan_beli || 'satuan lama')} (konversi ${formatDecimal(existing.konversi_satuan || 1)}). Periksa dan sesuaikan isian.</small>`;
            }

            if (selectedBatchId && !batchOptions.some(batchItem => String(batchItem.id) === String(selectedBatchId))) {
                batchOptions.push({
                    id: selectedBatchId,
                    no_batch: batch,
                    expired_date: expired,
                    qty: 0,
                    harga_beli: harga,
                    diskon,
                    ppn,
                    text: `${batch || 'Batch terpilih'} | ED ${expired || '-'} | Diskon ${formatDecimal(diskon, 0, 2)}% | PPN ${formatDecimal(ppn, 0, 2)}%`
                });
            }

            return `
                <tr class="receive-detail-row" data-po-detail-id="${escapeHtml(item.id)}" data-max="${maxQty}" data-konversi="${conversion}" data-satuan="${escapeHtml(item.satuan)}" data-satuan-stok="${escapeHtml(stockUnit)}">
                    <td data-mobile-label="Barang">
                        <div class="receive-item-cell">
                            <span class="receive-item-avatar"><i class="mdi mdi-pill"></i></span>
                            <div class="receive-item-copy">
                                <input type="hidden" name="purchase_order_detail_id[]" value="${item.id}">
                                <input type="hidden" name="obat_id[]" value="${item.obat_id}">
                                <strong>${escapeHtml(item.nama_obat)}</strong>
                                <small class="text-muted">${escapeHtml(item.kode_obat)} - ${escapeHtml(item.satuan)}</small>
                                ${conversion > 1 ? `<small class="text-muted">1 ${escapeHtml(item.satuan)} = ${conversion.toLocaleString('id-ID')} ${escapeHtml(stockUnit)}</small>` : ''}
                            </div>
                        </div>
                    </td>
                    <td data-mobile-label="PO / Sisa">
                        <span class="receive-qty-stack">
                            <strong>${Number(item.qty_po || 0).toLocaleString('id-ID')}</strong>
                            <small>Sisa ${maxQty.toLocaleString('id-ID')}</small>
                        </span>
                    </td>
                    <td data-mobile-label="Qty Diterima">
                        <div class="receive-qty-control">
                            <input type="number" class="form-control form-control-sm receive-qty" name="qty_diterima[]"
                                min="0" max="${maxQty}" step="0.01" value="${qtyValue}" inputmode="decimal"
                                aria-label="Qty diterima ${escapeHtml(item.nama_obat)}">
                            <button type="button" class="btn btn-sm btn-light receive-fill-max" title="Isi sisa PO"
                                aria-label="Isi seluruh sisa ${escapeHtml(item.nama_obat)}">
                                Max
                            </button>
                        </div>
                        <small class="receive-row-hint">Maks ${maxQty.toLocaleString('id-ID')} ${escapeHtml(item.satuan || '')}</small>
                        ${conversionHint}
                    </td>
                    <td data-mobile-label="No Batch">
                        <div class="receive-batch-picker">
                            <select class="form-select form-select-sm receive-batch-select" name="stok_batch_id[]"
                                aria-label="Pilih batch ${escapeHtml(item.nama_obat)}">
                                ${receiveBatchOptionsHtml(batchOptions, selectedBatchId)}
                            </select>
                            <input type="text" class="form-control form-control-sm" name="no_batch[]"
                                value="${escapeHtml(batch)}" placeholder="Batch manual"
                                aria-label="Nomor batch ${escapeHtml(item.nama_obat)}">
                            <small class="receive-batch-mode">Input manual jika batch belum tersedia.</small>
                            <div class="receive-batch-actions">
                                <button type="button" class="btn btn-outline-primary receive-add-batch" aria-label="Tambah batch ${escapeHtml(item.nama_obat)}">
                                    <i class="mdi mdi-plus" aria-hidden="true"></i> Tambah Batch
                                </button>
                                <button type="button" class="btn btn-outline-danger receive-remove-batch" aria-label="Hapus baris batch ${escapeHtml(item.nama_obat)}" disabled>
                                    <i class="mdi mdi-delete-outline" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </td>
                    <td data-mobile-label="Expired Date">
                        <div class="receive-expired-control">
                            <input type="text" class="form-control form-control-sm receive-expired-date"
                                name="expired_date[]" value="${escapeHtml(expired)}" placeholder="DD/MM/YYYY"
                                inputmode="numeric" maxlength="10" autocomplete="off"
                                aria-label="Tanggal kedaluwarsa ${escapeHtml(item.nama_obat)}, DD/MM/YYYY">
                            <button type="button" class="btn btn-sm btn-outline-secondary receive-expired-calendar"
                                aria-label="Pilih tanggal kedaluwarsa ${escapeHtml(item.nama_obat)}" title="Pilih tanggal kedaluwarsa">
                                <i class="mdi mdi-calendar-blank-outline" aria-hidden="true"></i>
                            </button>
                        </div>
                        <small class="receive-field-note">Ketik DD/MM/YYYY atau pilih kalender. Wajib untuk batch baru.</small>
                    </td>
                    <td data-mobile-label="Harga Beli">
                        <input type="text" class="form-control form-control-sm receive-price" name="harga_beli[]"
                            value="${formatRupiah(harga)}" inputmode="decimal" autocomplete="off"
                            aria-label="Harga beli ${escapeHtml(item.nama_obat)}">
                        <small class="receive-field-note">Harga per ${escapeHtml(item.satuan || 'satuan')}.</small>
                    </td>
                    <td data-mobile-label="Diskon %">
                        <div class="receive-discount-fields">
                            ${[diskon1, diskon2, diskon3].map((value, index) => `
                                <label class="receive-discount-field">
                                    <span>D${index + 1}</span>
                                    <input type="number" class="form-control form-control-sm receive-discount"
                                        name="diskon_${index + 1}[]" min="0" max="100" step="0.01"
                                        value="${value}" inputmode="decimal"
                                        aria-label="Diskon ${index + 1} persen ${escapeHtml(item.nama_obat)}">
                                    <span>%</span>
                                </label>
                            `).join('')}
                        </div>
                    </td>
                    <td data-mobile-label="PPN %">
                        <input type="number" class="form-control form-control-sm receive-tax" name="ppn[]"
                            min="0" max="100" step="0.01" value="${ppn}" inputmode="decimal"
                            aria-label="PPN persen ${escapeHtml(item.nama_obat)}">
                    </td>
                    <td data-mobile-label="Subtotal">
                        <strong class="receive-row-total">${formatRupiah(0)}</strong>
                    </td>
                    <td data-mobile-label="Status">
                        <span class="receive-row-check is-empty">
                            <i class="mdi mdi-minus-circle-outline"></i>
                            Belum diisi
                        </span>
                    </td>
                </tr>
            `;
        }

        $('#receiveItemSearch').select2({
            dropdownParent: $('#penerimaanModal'),
            width: '100%',
            placeholder: 'Cari / pilih nama atau kode barang dari PO...',
            allowClear: true,
            minimumResultsForSearch: 0,
            language: {
                noResults: () => 'Barang tidak ditemukan pada PO terpilih.',
                searching: () => 'Mencari barang...'
            }
        }).on('change', function() {
            filterReceiveItemRows();
        }).on('select2:select', function() {
            $('#receiveDetailRows .receive-detail-row:not(.d-none)').first()
                .find('.receive-qty').trigger('focus');
        }).on('select2:open', function() {
            document.querySelector('#penerimaanModal .select2-search__field')?.focus();
        });

        function filterReceiveItemRows() {
            let selectedId = String($('#receiveItemSearch').val() || '');
            let visible = 0;
            let rows = $('#receiveDetailRows .receive-detail-row');
            rows.each(function() {
                let row = $(this);
                let matchesItem = !selectedId || row.attr('data-po-detail-id') === selectedId;
                let matchesState = receiveRowFilter === 'all'
                    || (receiveRowFilter === 'filled' && Number(row.find('.receive-qty').val()) > 0)
                    || (receiveRowFilter === 'warning' && row.hasClass('is-warning'))
                    || (receiveRowFilter === 'empty' && row.hasClass('is-empty'));
                row.toggleClass('d-none', !matchesItem || !matchesState);
                if (matchesItem && matchesState) visible++;
            });
            $('#receiveVisibleRows').text(`${formatDecimal(visible)} dari ${formatDecimal(rows.length)} baris`);
            $('#receiveFilteredEmpty').toggleClass('d-none', !rows.length || visible > 0);
        }

        $('#receiveRowFilter').on('change', function() {
            receiveRowFilter = this.value;
            filterReceiveItemRows();
        });

        function focusReceiveIssue() {
            receiveRowFilter = 'warning';
            $('#receiveRowFilter').val('warning');
            $('#receiveItemSearch').val('').trigger('change');
            let row = $('#receiveDetailRows .is-warning').first();
            if (!row.length) return;
            row[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
            row.find('.is-invalid').first().trigger('focus');
        }

        $('#receiveFocusIssue').on('click', focusReceiveIssue);

        function receiveDetailEntries(po, existingDetails = []) {
            let savedByDetail = new Map();
            existingDetails.forEach(function(detail) {
                let key = String(detail.purchase_order_detail_id);
                if (!savedByDetail.has(key)) savedByDetail.set(key, []);
                savedByDetail.get(key).push(detail);
            });
            return (po.details || []).flatMap(function(item) {
                let saved = savedByDetail.get(String(item.id));
                if (saved?.length) return saved.map(detail => ({ item, detail }));
                return Number(item.outstanding_qty) > 0 ? [{ item, detail: null }] : [];
            });
        }

        function updateReceiveItemSearch(items = []) {
            let options = '<option value=""></option>';
            items.forEach(function(item) {
                let label = `${item.nama_obat || '-'} (${item.kode_obat || '-'}) - Sisa ${formatDecimal(item.outstanding_qty)} ${item.satuan || ''}`;
                options += `<option value="${escapeHtml(item.id)}">${escapeHtml(label)}</option>`;
            });

            $('#receiveItemSearch').html(options).val('').prop('disabled', !items.length).trigger('change');
        }

        function renderPoDetails(po, existingDetails = []) {
            let entries = receiveDetailEntries(po, existingDetails);
            let items = [...new Map(entries.map(entry => [entry.item.id, entry.item])).values()];
            $('#receiveDetailRows .receive-batch-select.select2-hidden-accessible').select2('destroy');
            $('#receiveDetailRows .receive-expired-date').each(function() { this._flatpickr?.destroy(); });
            $('#receiveDetailRows').empty();
            updateReceiveItemSearch(items);

            if (!items.length) {
                $('#receiveDetailEditor').addClass('d-none');
                $('#receiveDetailEmpty').removeClass('d-none');
                $('#receiveDetailLiveSummary').addClass('d-none');
                $('#receiveLineCount').text('0');
                recalculateReceiveTotals();
                return;
            }

            $('#receiveDetailRows').html(entries.map(entry => detailRowTemplate(entry.item, entry.detail)).join(''));

            $('#receiveLineCount').text(items.length.toLocaleString('id-ID'));
            $('#receiveDetailEditor').removeClass('d-none');
            $('#receiveDetailEmpty').addClass('d-none');

            initializeReceiveBatchSelects();
            updateReceiveBatchButtons();
            recalculateReceiveTotals();
        }

        function receiveExpiredDatePicker(input) {
            if (input.readOnly) return null;
            if (input._flatpickr) return input._flatpickr;
            return flatpickr(input, {
                dateFormat: 'd/m/Y', allowInput: true, clickOpens: false, disableMobile: true,
                parseDate: function(value) {
                    if (!validReceiveDate(value)) return undefined;
                    let [day, month, year] = value.split(/[/-]/).map(Number);
                    return new Date(year, month - 1, day);
                },
                onChange: recalculateReceiveTotals,
                onClose: recalculateReceiveTotals
            });
        }

        $(document).on('focusin', '.receive-expired-date', function() {
            receiveExpiredDatePicker(this);
        });

        $(document).on('input change', '.receive-expired-date', function() {
            if (!this.readOnly) maskReceiveExpiredDate(this);
        });

        $(document).on('click', '.receive-expired-calendar', function() {
            const input = $(this).siblings('.receive-expired-date')[0];
            const picker = receiveExpiredDatePicker(input);
            if (!picker) return;
            if (validReceiveDate(input.value)) picker.setDate(input.value, false, 'd/m/Y');
            picker.open();
        });

        function receiveGroupQuantities() {
            let quantities = new Map();
            $('.receive-detail-row').each(function() {
                let row = $(this);
                let key = row.data('po-detail-id') ?? this;
                quantities.set(key, (quantities.get(key) || 0) + (Number(row.find('.receive-qty').val()) || 0));
            });
            return quantities;
        }

        function remainingQtyForReceiveRow(row) {
            let qty = Number(row.find('.receive-qty').val()) || 0;
            let used = receiveGroupQuantities().get(row.data('po-detail-id') ?? row[0]) || 0;
            return roundMoney(Math.max(0, (Number(row.data('max')) || 0) - used + qty));
        }

        function updateReceiveBatchButtons() {
            let counts = new Map();
            let rows = $('#receiveDetailRows .receive-detail-row');
            rows.each(function() {
                let key = $(this).data('po-detail-id');
                counts.set(key, (counts.get(key) || 0) + 1);
            });
            rows.each(function() {
                let row = $(this);
                row.find('.receive-remove-batch').prop('disabled', counts.get(row.data('po-detail-id')) <= 1);
            });
            $('#receiveLineCount').text(formatDecimal(rows.length));
        }

        function validReceiveDate(value) {
            let match = /^(\d{2})([/-])(\d{2})\2(\d{4})$/.exec(value || '');
            if (!match) return false;
            let date = new Date(Date.UTC(Number(match[4]), Number(match[3]) - 1, Number(match[1])));
            return date.getUTCFullYear() === Number(match[4]) && date.getUTCMonth() + 1 === Number(match[3])
                && date.getUTCDate() === Number(match[1]);
        }

        function collectReceiveStats() {
            let itemCount = 0;
            let totalQty = 0;
            let totalSubtotal = 0;
            let totalDiscount = 0;
            let totalTax = 0;
            let grandTotal = 0;
            let invalidRows = 0;
            let totalOutstanding = 0;
            let rowCount = 0;
            let readyRows = 0;
            let emptyRows = 0;
            let firstIssue = '';
            let quantities = receiveGroupQuantities();
            let countedDetails = new Set();

            $('.receive-detail-row').each(function() {
                let row = $(this);
                rowCount++;
                let qty = Number(row.find('.receive-qty').val()) || 0;
                let price = parseCurrencyValue(row.find('.receive-price').val());
                let discount1 = normalizedDiscount(row.find('[name="diskon_1[]"]').val());
                let discount2 = normalizedDiscount(row.find('[name="diskon_2[]"]').val());
                let discount3 = normalizedDiscount(row.find('[name="diskon_3[]"]').val());
                let tax = normalizedPercent(row.find('.receive-tax').val());
                let max = Number(row.data('max')) || 0;
                let detailKey = row.data('po-detail-id') ?? this;
                let available = roundMoney(Math.max(0, max - (quantities.get(detailKey) || 0) + qty));
                row.find('.receive-qty').attr('max', available);
                row.find('.receive-row-hint').text(`Maks ${formatDecimal(available)} ${row.data('satuan') || 'satuan'} pada baris ini`);
                let conversion = Number(row.data('konversi')) || 1;
                let purchaseUnit = row.data('satuan') || 'satuan';
                let stockUnit = row.data('satuan-stok') || 'satuan stok';
                let selectedBatchId = row.find('.receive-batch-select').val();
                let batch = row.find('input[name="no_batch[]"]').val()?.trim();
                let expired = row.find('input[name="expired_date[]"]').val()?.trim();
                let hasBatchInfo = selectedBatchId ? Boolean(batch) : Boolean(batch && expired);
                let invalidQty = qty < 0 || (quantities.get(detailKey) || 0) - max > 0.00001;
                let invalidDate = qty > 0 && !selectedBatchId && !validReceiveDate(expired);
                let missingBatch = qty > 0 && !batch;
                let issue = invalidQty ? 'Qty seluruh batch melebihi sisa PO atau kurang dari 0.'
                    : missingBatch ? 'Lengkapi nomor batch.'
                    : invalidDate ? 'Periksa expired date (DD/MM/YYYY).' : '';
                row.find('.receive-qty').toggleClass('is-invalid', invalidQty).attr('aria-invalid', String(invalidQty));
                row.find('input[name="no_batch[]"]').toggleClass('is-invalid', missingBatch).attr('aria-invalid', String(missingBatch));
                row.find('input[name="expired_date[]"]').toggleClass('is-invalid', invalidDate).attr('aria-invalid', String(invalidDate));
                // Match the server's rounding for each receipt line before summing the invoice.
                let subtotal = roundMoney(qty * price);
                let taxBase = tieredDiscountNet(subtotal, discount1, discount2, discount3);
                let discountValue = roundMoney(Math.max(0, subtotal - taxBase));
                let taxValue = roundMoney(taxBase * (tax / 100));
                let total = roundMoney(taxBase + taxValue);
                let check = row.find('.receive-row-check');

                if (!countedDetails.has(detailKey)) {
                    totalOutstanding += max;
                    countedDetails.add(detailKey);
                }

                row.find('.receive-row-total').text(formatRupiah(total));
                row.find('.receive-conversion-hint').text(conversionText(qty, conversion, purchaseUnit, stockUnit));
                row.removeClass('is-filled is-warning is-empty');
                check.removeClass('is-ok is-warning is-empty');

                if (qty > 0) {
                    itemCount++;
                    totalQty += qty;
                    totalSubtotal += subtotal;
                    totalDiscount += discountValue;
                    totalTax += taxValue;
                    grandTotal += total;

                    if (!hasBatchInfo || issue) {
                        invalidRows++;
                        firstIssue ||= issue || 'Lengkapi batch dan expired date.';
                        row.addClass('is-warning');
                        check.addClass('is-warning').html(
                            `<i class="mdi mdi-alert-circle-outline"></i> ${escapeHtml(issue || 'Lengkapi batch/expired')}`);
                    } else {
                        readyRows++;
                        row.addClass('is-filled');
                        check.addClass('is-ok').html('<i class="mdi mdi-check-circle-outline"></i> Lengkap');
                    }
                } else if (invalidQty) {
                    invalidRows++;
                    firstIssue ||= issue;
                    row.addClass('is-warning');
                    check.addClass('is-warning').text(issue);
                } else {
                    emptyRows++;
                    row.addClass('is-empty');
                    check.addClass('is-empty').html('<i class="mdi mdi-minus-circle-outline"></i> Belum diisi');
                }
            });

            return {
                itemCount,
                totalQty,
                totalSubtotal,
                totalDiscount,
                totalTax,
                grandTotal,
                invalidRows,
                totalOutstanding,
                rowCount,
                readyRows,
                emptyRows,
                firstIssue
            };
        }

        function updateReceiveDetailSummary(stats) {
            $('#receiveDetailLiveSummary').toggleClass('d-none', stats.rowCount <= 0);
            $('#receiveReadyRows').text(`${Number(stats.readyRows || 0).toLocaleString('id-ID')} baris`);
            $('#receiveWarningRows').text(`${Number(stats.invalidRows || 0).toLocaleString('id-ID')} baris`);
            $('#receiveLiveQty').text(Number(stats.totalQty || 0).toLocaleString('id-ID'));
            $('#receiveLiveValue').text(formatRupiah(stats.grandTotal || 0));
            $('#receiveFocusIssue').prop('disabled', stats.invalidRows <= 0);
        }

        function syncInvoiceTotals(stats) {
            let subtotal = roundMoney(stats.totalSubtotal);
            let discount = roundMoney(stats.totalDiscount);
            let tax = roundMoney(stats.totalTax);
            let otherCostInput = $('input[name="biaya_lain"]');
            let paidInput = $('input[name="jumlah_dibayar"]');
            let receivedQty = Number(stats.totalQty) || 0;
            let otherCost = currentPoTotalQty > 0
                ? roundMoney(currentPoAdditionalCost * Math.min(receivedQty, currentPoTotalQty) / currentPoTotalQty)
                : 0;
            setMoneyInput('biaya_lain', otherCost);
            let grossTotal = roundMoney(Math.max(0, subtotal - discount + tax + otherCost));
            let compensationEnabled = $('#applySupplierCompensation').is(':checked') && supplierCompensationAvailable > 0;
            let compensationInput = $('#supplierCompensationDiscount');
            let maxCompensationDiscount = Math.min(grossTotal, supplierCompensationAvailable);
            let compensationDiscount = compensationEnabled ? parseCurrencyValue(compensationInput.val()) : 0;
            compensationDiscount = roundMoney(Math.min(maxCompensationDiscount, compensationDiscount));
            let payableTotal = roundMoney(Math.max(0, grossTotal - compensationDiscount));
            let paid = getMoneyInput('jumlah_dibayar');
            let isEditingPaid = paidInput.is(':focus');

            if (!isEditingPaid) {
                if (paymentPreset === 'full') {
                    paid = payableTotal;
                } else if (paymentPreset === 'half') {
                    paid = payableTotal / 2;
                } else if (paymentPreset === 'none') {
                    paid = 0;
                }
            }

            paid = Math.min(roundMoney(paid), payableTotal);

            let debt = roundMoney(Math.max(0, payableTotal - paid));
            let paymentStatus = paymentStatusFromAmounts(payableTotal, paid);

            if (grossTotal > 0 && payableTotal <= 0) {
                paymentStatus = 'lunas';
            }

            setMoneyInput('subtotal', subtotal);
            setMoneyInput('diskon', discount);
            setMoneyInput('pajak', tax);
            if (!compensationInput.is(':focus')) {
                setMoneyInput('supplier_compensation_discount', compensationDiscount);
            } else {
                compensationInput.data('raw-value', formatMoneyInputValue(compensationDiscount));
            }
            setMoneyInput('total_faktur', grossTotal);
            setMoneyInput('sisa_hutang', debt);
            $('input[name="status_pembayaran"]').val(paymentStatus);

            if (!otherCostInput.is(':focus')) {
                setMoneyElement(otherCostInput, otherCost);
            } else {
                otherCostInput.data('raw-value', formatMoneyInputValue(otherCost));
            }

            if (!isEditingPaid || paid !== parseCurrencyValue(paidInput.val())) {
                paidInput.val(isEditingPaid ? moneyEditValue(paid) : formatRupiah(paid));
                paidInput.data('raw-value', formatMoneyInputValue(paid));
            } else {
                paidInput.data('raw-value', formatMoneyInputValue(paid));
            }

            updateInvoicePaymentUi(payableTotal, paid, debt, paymentStatus);
            $('#supplierCompensationMax').text(formatRupiah(maxCompensationDiscount));
            $('#invoiceBoardFormula').text(compensationDiscount > 0
                ? `${formatRupiah(grossTotal)} - ganti rugi ${formatRupiah(compensationDiscount)}`
                : 'Sama dengan total asli faktur');

            return {
                total: grossTotal,
                payableTotal,
                paid,
                debt,
                status: paymentStatus,
                compensationDiscount
            };
        }

        function recalculateReceiveTotals() {
            let stats = collectReceiveStats();
            let invoice = syncInvoiceTotals(stats);
            let receivePercent = stats.totalOutstanding > 0 ? Math.min(100, (stats.totalQty / stats.totalOutstanding) *
                100) : 0;

            updateReceiveDetailSummary(stats);
            $('#receiveModalItemCount').text(stats.itemCount.toLocaleString('id-ID'));
            $('#receiveModalQtyCount, #summaryFilledQty').text(stats.totalQty.toLocaleString('id-ID'));
            $('#receiveGrandTotal').text(formatRupiah(invoice.total));
            $('#summaryReceivePercent').text(`${receivePercent.toFixed(0)}%`);
            $('#summaryReceiveMeter').css('width', `${receivePercent}%`);
            updateFormProgress(stats);
            filterReceiveItemRows();
        }

        $(document).on('input change', '.receive-qty, .receive-price, .receive-discount, .receive-tax, input[name="no_batch[]"], input[name="expired_date[]"], input[name="nomor_faktur"], input[name="tanggal_penerimaan"], input[name="tanggal_faktur"], input[name="tanggal_jatuh_tempo"], input[name="biaya_lain"], input[name="supplier_compensation_discount"], input[name="jumlah_dibayar"]', function() {
            let input = $(this);

            if (input.attr('name') === 'jumlah_dibayar') {
                paymentPreset = 'manual';
            }

            if (input.hasClass('receive-qty')) {
                let available = remainingQtyForReceiveRow(input.closest('.receive-detail-row'));
                if (Number(input.val()) > available) input.val(available);
            }

            if (input.hasClass('receive-tax') || input.hasClass('receive-discount')) {
                setReceiveBatchMode(input.closest('.receive-detail-row').find('.receive-batch-select'), true);
            }

            recalculateReceiveTotals();
        });

        $('#applySupplierCompensation').on('change', function() {
            let enabled = $(this).is(':checked');
            let input = $('#supplierCompensationDiscount');
            input.prop('disabled', !enabled);

            if (enabled) {
                let grossTotal = Math.max(
                    0,
                    getMoneyInput('subtotal')
                        - getMoneyInput('diskon')
                        + getMoneyInput('pajak')
                        + getMoneyInput('biaya_lain')
                );
                setMoneyInput(
                    'supplier_compensation_discount',
                    Math.min(grossTotal, supplierCompensationAvailable)
                );
            } else {
                setMoneyInput('supplier_compensation_discount', 0);
            }

            recalculateReceiveTotals();
        });

        $(document).on('focus', '.invoice-money:not([readonly]), .receive-price', function() {
            let input = $(this);
            input.val(moneyEditValue(input.val()));
            this.select();
        });

        $(document).on('blur', '.invoice-money:not([readonly]), .receive-price', function() {
            let input = $(this);
            setMoneyElement(input, parseCurrencyValue(input.val()));
            recalculateReceiveTotals();
        });

        $('.receive-payment-action').on('click', function() {
            let action = $(this).data('payment-action');
            let total = Math.max(0, getMoneyInput('total_faktur') - getMoneyInput('supplier_compensation_discount'));
            let paid = 0;
            paymentPreset = action;

            if (action === 'half') {
                paid = total / 2;
            }

            if (action === 'full') {
                paid = total;
            }

            setMoneyInput('jumlah_dibayar', paid);
            recalculateReceiveTotals();
        });

        $(document).on('change', '.receive-batch-select', function() {
            setReceiveBatchMode($(this));
            recalculateReceiveTotals();
        });

        $(document).on('click', '.receive-fill-max', function() {
            let row = $(this).closest('.receive-detail-row');
            row.find('.receive-qty').val(remainingQtyForReceiveRow(row)).trigger('input');
        });

        $(document).on('click', '.receive-add-batch', function() {
            let row = $(this).closest('.receive-detail-row');
            let item = currentReceiptPo?.details.find(item => String(item.id) === String(row.data('po-detail-id')));
            if (!item) return;
            let detail = { qty_diterima: 0, harga_beli: parseCurrencyValue(row.find('.receive-price').val()),
                diskon_1: row.find('[name="diskon_1[]"]').val(), diskon_2: row.find('[name="diskon_2[]"]').val(),
                diskon_3: row.find('[name="diskon_3[]"]').val(), ppn: row.find('.receive-tax').val() };
            let added = $(detailRowTemplate(item, detail));
            row.after(added);
            initializeReceiveBatchSelects(added);
            updateReceiveBatchButtons();
            receiveRowFilter = 'all';
            $('#receiveRowFilter').val('all');
            recalculateReceiveTotals();
            markReceiptDirty();
            added.find('.receive-qty').trigger('focus');
        });

        $(document).on('click', '.receive-remove-batch', function() {
            let row = $(this).closest('.receive-detail-row');
            if ($(this).prop('disabled')) return;
            row.find('.select2-hidden-accessible').select2('destroy');
            row.find('.receive-expired-date').each(function() { this._flatpickr?.destroy(); });
            row.remove();
            updateReceiveBatchButtons();
            recalculateReceiveTotals();
            markReceiptDirty();
        });

        $(document).on('keydown', '#receiveDetailRows input', function(event) {
            if (event.key !== 'Enter' || event.isComposing || event.originalEvent?.isComposing) return;
            event.preventDefault();
            let name = $(this).attr('name');
            let rows = $('#receiveDetailRows .receive-detail-row:not(.d-none)');
            let index = rows.index($(this).closest('.receive-detail-row'));
            let next = rows.eq(index + (event.shiftKey ? -1 : 1));
            if (next.length && index + (event.shiftKey ? -1 : 1) >= 0) {
                next.find('input').filter(function() { return this.name === name; }).first().trigger('focus');
            }
        });

        $('#fillAllOutstanding').on('click', function() {
            $('#receiveItemSearch').val('').trigger('change');
            let quantities = receiveGroupQuantities();
            let filled = new Set();
            $('.receive-detail-row').each(function() {
                let row = $(this);
                let key = row.data('po-detail-id');
                if (filled.has(key)) return;
                let current = Number(row.find('.receive-qty').val()) || 0;
                row.find('.receive-qty').val(roundMoney(Math.max(0, (Number(row.data('max')) || 0) - (quantities.get(key) || 0) + current)));
                filled.add(key);
            });
            recalculateReceiveTotals();
            markReceiptDirty();
        });

        $('#clearAllQty').on('click', function() {
            $('#receiveItemSearch').val('').trigger('change');
            $('.receive-detail-row .receive-qty').val(0);
            recalculateReceiveTotals();
            markReceiptDirty();
        });

        function updateReceiveSummary(summary, recordsTotal) {
            let total = Number(summary.total ?? recordsTotal) || 0;
            let draft = Number(summary.draft) || 0;
            let posted = Number(summary.posted) || 0;
            let cancelled = Number(summary.cancelled) || 0;

            $('#receiveTotalCount, #receiveAllFilterCount').text(total.toLocaleString('id-ID'));
            $('#receiveDraftCount, #receiveDraftFilterCount').text(draft.toLocaleString('id-ID'));
            $('#receivePostedCount, #receivePostedFilterCount').text(posted.toLocaleString('id-ID'));
            $('#receiveCancelledFilterCount').text(cancelled.toLocaleString('id-ID'));
            $('#receiveTotalValue').text(formatRupiah(summary.grand_total));
            $('#receiveTotalQty').text(Number(summary.total_qty || 0).toLocaleString('id-ID'));
            $('#receiveCancelledInsight').text(cancelled.toLocaleString('id-ID'));
            $('#receivePeriodLabel').text(receiveDateStart && receiveDateEnd
                ? `${formatDateDisplay(receiveDateStart)} – ${formatDateDisplay(receiveDateEnd)}`
                : 'Semua tanggal');
        }

        function renderReceiveItems(row, type) {
            const total = `${formatDecimal(row.total_barang)} item / ${formatDecimal(row.total_qty)}`;
            if (type !== 'display' || !row.obat_dipilih_details?.length) return total;

            // DataTables already escapes the nested medicine strings in the response.
            const medicine = row.obat_dipilih_details[0];
            return `<span class="receive-medicine-receipt-total">Total penerimaan: ${total}</span><div class="receive-medicine-matches">
                <div class="receive-medicine-match-title">
                    <strong>${medicine.nama_obat}</strong>
                    <span>${medicine.kode_obat || '-'}</span>
                </div>
                ${row.obat_dipilih_details.map(detail => `
                <div class="receive-medicine-match">
                    <dl class="receive-medicine-batch-meta">
                        <div><dt>Qty diterima</dt><dd>${formatDecimal(detail.qty_diterima)} ${detail.satuan}</dd></div>
                        <div><dt>Batch</dt><dd>${detail.no_batch || '-'}</dd></div>
                        <div><dt>Kedaluwarsa</dt><dd>ED: ${escapeHtml(formatDateDisplay(detail.expired_date))}</dd></div>
                    </dl>
                </div>
            `).join('')}</div>`;
        }

        function renderReceiveMedicineOption(medicine) {
            if (!medicine.id || !medicine.nama_obat) return medicine.text;
            return $(`<span class="receive-medicine-option">
                <strong>${escapeHtml(medicine.nama_obat)}</strong>
                <small>Kode: ${escapeHtml(medicine.kode_obat || '-')}</small>
            </span>`);
        }

        function renderReceiveUrgentBadge(row) {
            return row.jenis_pembelian === 'urgent'
                ? '<span class="receive-urgent-badge"><i class="mdi mdi-lightning-bolt-outline" aria-hidden="true"></i> Penerimaan Mendesak</span>'
                : '';
        }

        function renderReceiveMedicineCard(row) {
            // Receipt text is escaped by the DataTables endpoint; actions are its trusted HTML.
            return `<article class="receive-medicine-result-card">
                <header class="receive-medicine-result-card-header">
                    <div><small>Nomor penerimaan</small><h6>${row.nomor_penerimaan || '-'}</h6>${renderReceiveUrgentBadge(row)}</div>
                    ${statusBadge(row.status)}
                </header>
                <dl class="receive-medicine-receipt-meta">
                    <div class="is-wide"><dt>Supplier</dt><dd>${row.supplier || '-'}</dd></div>
                    <div><dt>Tanggal terima</dt><dd>${escapeHtml(formatDateDisplay(row.tanggal))}</dd></div>
                    <div><dt>Nomor PO</dt><dd>${row.no_po || '-'}</dd></div>
                    <div><dt>Nomor faktur</dt><dd>${row.nomor_faktur || '-'}</dd></div>
                    <div><dt>Total faktur</dt><dd>${formatRupiah(row.grand_total)}</dd></div>
                </dl>
                <div class="receive-medicine-result-card-body">${renderReceiveItems(row, 'display')}</div>
                <footer class="receive-medicine-result-card-footer">
                    <span>Aksi penerimaan</span>
                    <div class="purchase-action-group">${row.actions || ''}</div>
                </footer>
            </article>`;
        }

        function updateReceiveMedicineResults(table) {
            const filtered = Boolean(receiveMedicineId);
            $('#receiveTableSection').toggleClass('is-medicine-filtered', filtered);
            $('#receiveMedicineResults').prop('hidden', !filtered).attr('aria-busy', 'false');
            if (!filtered) {
                $('#receiveMedicineResultList').empty();
                $('#receiveMedicineResultCount').text('');
                return;
            }

            const rows = table.rows({ page: 'current' }).data().toArray();
            const page = table.page.info();
            $('#receiveMedicineResultCount').text(rows.length
                ? `${formatDecimal(page.start + 1)}–${formatDecimal(page.end)} dari ${formatDecimal(page.recordsDisplay)} penerimaan`
                : '0 penerimaan ditemukan');
            $('#receiveMedicineResultList').html(rows.length
                ? rows.map(renderReceiveMedicineCard).join('')
                : `<div class="receive-medicine-results-empty">
                    <i class="mdi mdi-package-variant" aria-hidden="true"></i>
                    <strong>Belum ada penerimaan yang sesuai</strong>
                    <p>Coba ubah tanggal, status, atau pencarian nomor penerimaan. Pilih obat lain untuk mencari kembali.</p>
                </div>`);
        }

        $('#tablePenerimaan').on('preXhr.dt', function() {
            if (!receiveMedicineId) return;
            $('#receiveMedicineResults').attr('aria-busy', 'true');
            $('#receiveMedicineResultCount').text('Memuat penerimaan...');
            $('#receiveMedicineResultList').html('<div class="receive-medicine-results-empty"><i class="mdi mdi-loading mdi-spin" aria-hidden="true"></i><span>Memuat riwayat penerimaan obat...</span></div>');
        });

        let PenerimaanTable = $('#tablePenerimaan').DataTable({
            processing: true,
            serverSide: true,
            responsive: window.matchMedia('(min-width: 768px)').matches,
            autoWidth: false,
            dom: 'rt<"receive-table-footer"ip>',
            pagingType: 'simple_numbers',
            pageLength: 10,
            order: [
                [7, 'desc']
            ],
            ajax: {
                url: '{{ route("penerimaan.table") }}',
                type: 'GET',
                data: function(request) {
                    request.purchase_order_id = selectedPurchaseOrderId || '';
                    request.obat_id = receiveMedicineId;
                    request.date_start = receiveDateStart;
                    request.date_end = receiveDateEnd;
                },
                dataSrc: function(response) {
                    updateReceiveSummary(response.summary || {}, response.recordsTotal);
                    return response.data || [];
                }
            },
            columns: [{
                    data: 'DT_RowIndex',
                    orderable: false,
                    searchable: false,
                    render: data => `<span class="purchase-row-number">${escapeHtml(data)}</span>`
                },
                {
                    data: 'status',
                    render: data => statusBadge(data)
                },
                {
                    data: 'nomor_penerimaan',
                    render: (data, type, row) => type === 'display'
                        ? `<span class="purchase-po-number"><i class="mdi mdi-receipt-text-outline"></i>${escapeHtml(data)}</span>${renderReceiveUrgentBadge(row)}`
                        : data
                },
                {
                    data: 'no_po',
                    render: data => `<span class="purchase-po-number"><i class="mdi mdi-file-document-outline"></i>${escapeHtml(data)}</span>`
                },
                {
                    data: 'supplier',
                    render: data => `<span class="purchase-badge is-distributor"><i class="mdi mdi-truck-delivery-outline"></i>${escapeHtml(data)}</span>`
                },
                {
                    data: 'nomor_faktur',
                    render: data => escapeHtml(data)
                },
                {
                    data: 'nomor_surat_jalan',
                    render: data => escapeHtml(data || '-')
                },
                {
                    data: 'tanggal',
                    render: data => `<span class="purchase-date"><i class="mdi mdi-calendar-blank-outline"></i>${formatDateDisplay(data)}</span>`
                },
                {
                    data: null,
                    render: renderReceiveItems
                },
                {
                    data: 'grand_total',
                    render: data => `<span class="purchase-money"><i class="mdi mdi-cash"></i>${formatRupiah(data)}</span>`
                },
                {
                    data: 'user',
                    render: data => `<span class="purchase-user"><span class="purchase-user-avatar">${escapeHtml(getInitials(data))}</span><span>${escapeHtml(data)}</span></span>`
                },
                {
                    data: 'actions',
                    orderable: false,
                    searchable: false,
                    render: data => `<div class="purchase-action-group">${data || ''}</div>`
                }
            ],
            columnDefs: [{
                targets: [0, 11],
                className: 'text-center'
            }],
            createdRow: function(row) {
                const mobileLabels = [
                    'No', 'Status', 'Nomor Penerimaan', 'Nomor PO', 'Supplier', 'Faktur',
                    'Surat Jalan', 'Tanggal', 'Item / Qty', 'Total Faktur', 'User', 'Aksi'
                ];

                $(row).children('td').each(function(index) {
                    $(this).attr('data-mobile-label', mobileLabels[index] || '');
                });

                let actionGroup = $(row).children('td').eq(11).find('.purchase-action-group');
                if (actionGroup.length) {
                    actionGroup.prepend(`
                        <button type="button" class="btn btn-sm btn-light receive-mobile-more"
                            aria-expanded="false" title="Tampilkan informasi tambahan">
                            <i class="mdi mdi-information-outline"></i>
                            <span>Info</span>
                        </button>
                    `);
                }
            },
            drawCallback: function() {
                updateReceiveMedicineResults(this.api());
                let table = $('#tablePenerimaan, #receiveMedicineResultList');
                table.find('.btn-info').attr('title', 'Lihat detail penerimaan');
                table.find('.btn-print-receipt').attr('title', 'Cetak penerimaan');
                table.find('.btn-success').attr('title', 'Edit draft penerimaan');
                table.find('.btn-primary').attr('title', 'Posting penerimaan ke stok');
                table.find('.btn-warning').attr('title', 'Batalkan penerimaan');
                table.find('.btn-danger').attr('title', 'Hapus draft penerimaan');
                table.find('.purchase-action-group .btn[title]').each(function() {
                    $(this).attr('aria-label', $(this).attr('title'));
                });
            },
            language: {
                processing: '<span class="d-inline-flex align-items-center gap-2"><i class="mdi mdi-loading mdi-spin"></i> Memuat penerimaan...</span>',
                emptyTable: selectedPurchaseOrderId ? 'Belum ada penerimaan untuk PO ini.' : 'Belum ada penerimaan barang.',
                zeroRecords: 'Penerimaan yang dicari tidak ditemukan.',
                info: 'Menampilkan _START_-_END_ dari _TOTAL_ data',
                infoEmpty: 'Menampilkan 0 data',
                paginate: {
                    previous: '<i class="mdi mdi-chevron-left"></i>',
                    next: '<i class="mdi mdi-chevron-right"></i>'
                }
            }
        });

        let receiveSearchTimer;

        $('#searchPenerimaan').on('input', function() {
            let searchValue = this.value;
            $(this).closest('.purchase-search').toggleClass('has-value', Boolean(searchValue));
            clearTimeout(receiveSearchTimer);
            receiveSearchTimer = setTimeout(function() {
                PenerimaanTable.search(searchValue).draw();
            }, 250);
        });

        $('#clearReceiveSearch').on('click', function() {
            $('#searchPenerimaan').val('').trigger('input').focus();
        });

        $('.purchase-filter-chip').on('click', function() {
            $('.purchase-filter-chip').removeClass('is-active').attr('aria-pressed', 'false');
            $(this).addClass('is-active').attr('aria-pressed', 'true');
            PenerimaanTable.column(1).search($(this).data('status') || '').draw();
        });

        function formatDateParameter(date) {
            if (!date) return '';
            return moment(date).format('YYYY-MM-DD');
        }

        function applyReceiveDateRange(startDate, endDate) {
            receiveDateStart = formatDateParameter(startDate);
            receiveDateEnd = formatDateParameter(endDate);
            $('#receiveDateRange').closest('.purchase-date-input').addClass('has-value');
            PenerimaanTable.ajax.reload();
        }

        receiveDatePicker = flatpickr('#receiveDateRange', {
            mode: 'range',
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd M Y',
            defaultDate: selectedPurchaseOrderId ? [] : [receiveDateStart, receiveDateEnd],
            locale: {
                rangeSeparator: ' - '
            },
            onChange: function(selectedDates) {
                if (selectedDates.length === 2) {
                    $('#receiveDatePreset').val('');
                    applyReceiveDateRange(selectedDates[0], selectedDates[1]);
                }
            },
            onClose: function(selectedDates) {
                if (selectedDates.length === 1) this.clear();
            }
        });

        $('#receiveDatePreset').val(selectedPurchaseOrderId ? '' : 'this_month');
        $('#receiveDateRange').closest('.purchase-date-input').toggleClass('has-value', !selectedPurchaseOrderId);

        $('#receiveMedicineFilter').select2({
            width: '100%',
            placeholder: 'Ketik nama atau kode obat...',
            dropdownParent: $('.receive-medicine-select'),
            templateResult: renderReceiveMedicineOption,
            templateSelection: renderReceiveMedicineOption,
            minimumResultsForSearch: 0,
            allowClear: false,
            ajax: {
                url: '{{ route("penerimaan.receiptMedicines") }}',
                dataType: 'json',
                delay: 250,
                data: params => ({
                    q: params.term || '',
                    page: params.page || 1,
                    purchase_order_id: selectedPurchaseOrderId || ''
                })
            },
            language: {
                noResults: () => 'Obat tidak ditemukan dalam penerimaan.',
                searching: () => 'Mencari obat...',
                loadingMore: () => 'Memuat obat lainnya...',
                errorLoading: () => 'Daftar obat gagal dimuat. Silakan coba lagi.'
            }
        }).on('change', function() {
            receiveMedicineId = this.value || '';
            $('#clearReceiveMedicineFilter').prop('disabled', !receiveMedicineId);
            $('#receiveTableSection').toggleClass('is-medicine-filtered', Boolean(receiveMedicineId));
            $('#receiveMedicineResults').prop('hidden', !receiveMedicineId);

            if (receiveMedicineId) {
                receiveDateStart = '';
                receiveDateEnd = '';
                receiveDatePicker.clear(false);
                $('#receiveDatePreset').val('');
                $('#receiveDateRange').closest('.purchase-date-input').removeClass('has-value');
            }

            $('#receiveMedicineFilterHint').text(receiveMedicineId
                ? 'Periode diatur ke semua tanggal saat memilih obat. Gunakan filter tanggal dan status untuk mempersempit hasil.'
                : 'Ketik nama atau kode obat, lalu pilih obat untuk melihat riwayat penerimaan dan batch-nya.');
            PenerimaanTable.ajax.reload();
        });

        $('#receiveMedicineFilter').on('select2:open', function() {
            $('.receive-medicine-select .select2-dropdown').addClass('receive-medicine-dropdown');
            $('.receive-medicine-select .select2-search__field')
                .attr('placeholder', 'Cari nama / kode obat')
                .attr('aria-label', 'Cari nama atau kode obat dalam penerimaan');
        });

        $('#clearReceiveMedicineFilter').on('click', function() {
            $('#receiveMedicineFilter').val(null).trigger('change');
            $('.receive-medicine-select .select2-selection').trigger('focus');
        });

        $('#clearReceiveDateRange').on('click', function() {
            receiveDateStart = '';
            receiveDateEnd = '';
            receiveDatePicker.clear();
            $('#receiveDatePreset').val('');
            $('#receiveDateRange').closest('.purchase-date-input').removeClass('has-value');
            PenerimaanTable.ajax.reload();
        });

        $('#receiveDatePreset').on('change', function() {
            let preset = this.value;
            if (!preset) return;

            let today = moment().startOf('day');
            let startDate = today.clone();
            let endDate = today.clone();

            if (preset === '7days') startDate.subtract(6, 'days');
            if (preset === '30days') startDate.subtract(29, 'days');
            if (preset === 'this_month') {
                startDate.startOf('month');
                endDate.endOf('month');
            }

            receiveDatePicker.setDate([startDate.format('YYYY-MM-DD'), endDate.format('YYYY-MM-DD')], false);
            applyReceiveDateRange(startDate, endDate);
        });

        $('#receivePageLength').on('change', function() {
            PenerimaanTable.page.len(Number(this.value)).draw();
        });

        $('#refreshReceiveTable').on('click', function() {
            $(this).addClass('is-loading').prop('disabled', true);
            PenerimaanTable.ajax.reload(null, false);
        });

        $('#receiveMobileFilterToggle').on('click', function() {
            let filterBar = $('#receiveFilterBar');
            let isOpen = !filterBar.hasClass('is-mobile-open');

            filterBar.toggleClass('is-mobile-open', isOpen);
            $(this)
                .toggleClass('is-active', isOpen)
                .attr('aria-expanded', isOpen ? 'true' : 'false')
                .attr('title', isOpen ? 'Tutup filter' : 'Buka filter')
                .attr('aria-label', isOpen ? 'Tutup filter' : 'Buka filter')
                .find('i')
                .toggleClass('mdi-tune-variant', !isOpen)
                .toggleClass('mdi-chevron-up', isOpen);
        });

        $('#penerimaanModal').on('click', '[data-receive-section]', function() {
            document.getElementById($(this).data('receive-section'))?.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'start'
            });
        });

        $('#penerimaanModal').on('click', '.receive-mobile-section-toggle', function() {
            let button = $(this);
            let panel = $(button.data('mobile-panel'));
            let isOpen = !panel.hasClass('is-mobile-details-open');

            panel.toggleClass('is-mobile-details-open', isOpen);
            button.attr('aria-expanded', isOpen ? 'true' : 'false');
            button.find('i')
                .toggleClass('mdi-chevron-down', !isOpen)
                .toggleClass('mdi-chevron-up', isOpen);
        });

        $('#tablePenerimaan').on('click', '.receive-mobile-more', function() {
            let button = $(this);
            let row = button.closest('tr');
            let isExpanded = !row.hasClass('is-mobile-expanded');

            row.toggleClass('is-mobile-expanded', isExpanded);
            button
                .attr('aria-expanded', isExpanded ? 'true' : 'false')
                .attr('title', isExpanded ? 'Sembunyikan informasi tambahan' : 'Tampilkan informasi tambahan')
                .attr('aria-label', isExpanded ? 'Sembunyikan informasi tambahan' : 'Tampilkan informasi tambahan')
                .find('span')
                .text(isExpanded ? 'Ringkas' : 'Info');
            button.find('i')
                .toggleClass('mdi-information-outline', !isExpanded)
                .toggleClass('mdi-chevron-up', isExpanded);
        });

        $('#tablePenerimaan').on('xhr.dt', function(event, settings, response) {
            $('#refreshReceiveTable').removeClass('is-loading').prop('disabled', false);
            if (receiveMedicineId && !response) {
                $('#receiveMedicineResults').attr('aria-busy', 'false');
                $('#receiveMedicineResultCount').text('Data gagal dimuat');
                $('#receiveMedicineResultList').html(`<div class="receive-medicine-results-empty">
                    <i class="mdi mdi-alert-circle-outline" aria-hidden="true"></i>
                    <strong>Riwayat penerimaan gagal dimuat</strong>
                    <p>Tekan tombol muat ulang data untuk mencoba kembali.</p>
                </div>`);
                return true;
            }
        });

        $('#scrollReceiveTable').on('click', function() {
            document.getElementById('receiveTableSection')?.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        });

        function openNextInvoice(poId) {
            $.get('{{ route("penerimaan.purchaseOrderDetail", ":id") }}'.replace(':id', poId))
                .done(function(po) {
                    if (!po.can_create_receipt) {
                        Swal.fire('Faktur sudah disimpan', 'Seluruh qty PO sudah masuk ke penerimaan. Tidak ada sisa untuk faktur berikutnya.', 'success');
                        return;
                    }
                    pendingReceiptPo = po;
                    pendingInvoiceMode = 'split';
                    editMode = false;
                    $('#penerimaanModal').modal('show');
                }).fail(function(xhr) {
                    Swal.fire('Faktur sudah disimpan', xhr.responseJSON?.message ||
                        'Form faktur berikutnya belum dapat dimuat. Buka daftar PO untuk melanjutkan pencatatan.', 'warning');
                });
        }

        $('#penerimaanForm').on('submit', function(e) {
            e.preventDefault();
            if (receiptSaving) return;
            $(document.activeElement).filter('.invoice-money, .receive-price').trigger('blur');
            recalculateReceiveTotals();

            let itemStats = collectReceiveStats();
            let hasValidItem = itemStats.itemCount > 0 && itemStats.invalidRows === 0;

            if (!hasValidItem) {
                $('#receiveItemSearch').val('').trigger('change');
                updateFormProgress();
                document.getElementById('receiveDetailSection')?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
                Swal.fire({
                    icon: 'warning',
                    title: 'Detail barang belum lengkap',
                    text: itemStats.firstIssue || (itemStats.itemCount > 0 ?
                        'Lengkapi batch atau expired date pada item yang diterima.' :
                        'Isi minimal satu qty barang yang diterima.')
                });
                return;
            }

            if (!isUrgentReceipt() && (!$('input[name="nomor_faktur"]').val()?.trim() || !$('input[name="tanggal_faktur"]').val()?.trim())) {
                updateFormProgress();
                document.getElementById('receiveInvoiceSection')?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
                Swal.fire({
                    icon: 'warning',
                    title: 'Faktur belum lengkap',
                    text: 'Isi nomor dan tanggal faktur sebelum menyimpan draft.'
                });
                return;
            }

            let id = $('#penerimaan_id').val();
            let url = id ? '{{ route("penerimaan.update", ":id") }}'.replace(':id', id) :
                '{{ route("penerimaan.store") }}';
            let method = id ? 'PUT' : 'POST';
            let createNextInvoice = !id && receiptInvoiceMode === 'split'
                && e.originalEvent?.submitter?.id === 'submitPenerimaanNextInvoice';
            let poId = $('#purchase_order_id').val();
            receiptSaving = true;
            $('#penerimaanForm').prop('inert', true);
            $('#penerimaanModal .receive-form-buttons').addClass('is-saving');
            $('#receiveSaveStatus').removeClass('is-dirty is-saving is-saved is-error')
                .addClass('is-saving').text('Sedang menyimpan draft...');
            $('#submitPenerimaanForm, #submitPenerimaanNextInvoice').prop('disabled', true);

            $.ajax({
                url: url,
                type: method,
                // Large POs exceed PHP's max_input_vars when sent as form data.
                contentType: 'application/json; charset=UTF-8',
                dataType: 'json',
                headers: { Accept: 'application/json' },
                data: penerimaanJsonPayload(serializePenerimaanForm()),
                success: function(response) {
                    if (response?.status !== 'success' || !Number.isSafeInteger(Number(response.data?.id))
                        || Number(response.data.id) <= 0 || typeof response.data.nomor_penerimaan !== 'string'
                        || !response.data.nomor_penerimaan.trim()
                        || (id && String(response.data.id) !== String(id))) {
                        showReceiptSaveError({ responseJSON: response });
                        return;
                    }
                    $('#penerimaan_id').val(response.data.id);
                    $('#nomor_penerimaan').val(response.data.nomor_penerimaan);
                    receiptSaving = false;
                    receiptDirty = false;
                    receiptAllowClose = true;
                    $('#penerimaanForm').prop('inert', false);
                    $('#receiveSaveStatus').removeClass('is-dirty is-saving is-saved is-error')
                        .addClass('is-saved').text('Draft sudah tersimpan');
                    if (createNextInvoice) {
                        $('#penerimaanModal').one('hidden.bs.modal', function() {
                            openNextInvoice(poId);
                        });
                    }
                    $('#penerimaanModal').modal('hide');
                    Swal.fire({
                        icon: 'success',
                        title: response.message,
                        text: response.data.nomor_penerimaan,
                        toast: true,
                        position: 'top-end',
                        timer: 3000,
                        timerProgressBar: true,
                        showConfirmButton: false
                    });
                    PenerimaanTable.ajax.reload(null, false);
                },
                error: showReceiptSaveError,
                complete: function() {
                    receiptSaving = false;
                    $('#penerimaanForm').prop('inert', false);
                    $('#penerimaanModal .receive-form-buttons').removeClass('is-saving');
                    $('#submitPenerimaanForm, #submitPenerimaanNextInvoice').prop('disabled', false);
                }
            });
        });

        window.editPenerimaan = function(id) {
            $.get('{{ route("penerimaan.edit", ":id") }}'.replace(':id', id), function(response) {
                resetPenerimaanForm(false);
                editMode = true;
                let header = response.header;
                let po = response.po_payload;

                $('#penerimaanModal').one('shown.bs.modal', function() {
                    $('#penerimaanModalLabel').text('Edit Penerimaan Barang');
                    $('#submitPenerimaanForm').html('<i class="mdi mdi-content-save-outline"></i> Perbarui Draft');
                    paymentPreset = 'manual';
                    $('#penerimaan_id').val(header.id);
                    $('#nomor_penerimaan').val(header.nomor_penerimaan);
                    $('input[name="nomor_faktur"]').val(header.nomor_faktur);
                    $('input[name="nomor_surat_jalan"]').val(header.nomor_surat_jalan);
                    receiveDateControl.setDate(formatDateInput(header.tanggal_penerimaan), false);
                    invoiceDateControl.setDate(formatDateInput(header.tanggal_faktur), false);
                    invoiceDueDateControl.setDate(formatDateInput(header.tanggal_jatuh_tempo), false);
                    $('input[name="status_pembayaran"]').val(header.status_pembayaran || 'belum_dibayar');
                    setMoneyInput('subtotal', header.subtotal);
                    setMoneyInput('diskon', header.diskon ?? header.total_diskon);
                    setMoneyInput('pajak', header.pajak ?? header.total_ppn);
                    setMoneyInput('biaya_lain', header.biaya_lain);
                    setMoneyInput('total_faktur', header.total_faktur ?? header.grand_total);
                    setMoneyInput('jumlah_dibayar', header.jumlah_dibayar);
                    setMoneyInput('sisa_hutang', Math.max(0,
                        Number(header.total_faktur ?? header.grand_total ?? 0) -
                        Number(header.supplier_compensation_discount || 0) -
                        Number(header.jumlah_dibayar || 0)));
                    $('textarea[name="catatan"]').val(header.catatan || '');

                    applyPurchaseOrder(po);
                    let compensationDiscount = Number(header.supplier_compensation_discount || 0);
                    $('#applySupplierCompensation').prop('checked', compensationDiscount > 0);
                    $('#supplierCompensationDiscount').prop('disabled', compensationDiscount <= 0);
                    setMoneyInput('supplier_compensation_discount', compensationDiscount);
                    renderPoDetails(po, header.details || []);
                    $('#receivePoRevisionNotice').toggleClass('d-none', !header.requires_po_review);
                });

                $('#penerimaanModal').modal('show');
            }).fail(function(xhr) {
                Swal.fire('Tidak bisa edit', xhr.responseJSON?.message || 'Data penerimaan tidak bisa dimuat.', 'error');
            });
        };

        $('#detailReceiveMedicineSearch').select2({
            dropdownParent: $('#detailReceiveMedicineDropdown'),
            width: '100%',
            placeholder: 'Semua obat · cari nama atau kode obat...',
            allowClear: true,
            minimumResultsForSearch: 0,
            language: {
                noResults: () => 'Obat tidak ditemukan dalam penerimaan ini.',
                searching: () => 'Mencari obat...'
            }
        }).on('change', filterReceiptDetailItems).on('select2:open', function() {
            $('#detailReceiveMedicineDropdown .select2-search__field')
                .attr('placeholder', 'Ketik nama atau kode obat')
                .attr('aria-label', 'Cari nama atau kode obat dalam penerimaan')
                .trigger('focus');
        });
        $('#detailReceiveMedicineDropdown .select2-selection')
            .attr('aria-label', 'Cari obat dalam penerimaan')
            .attr('aria-describedby', 'detailReceiveFilterCount');
        document.getElementById('detailReceiveMedicineDropdown').addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && $('#detailReceiveMedicineSearch').data('select2')?.isOpen()) {
                event.stopPropagation();
                $('#detailReceiveMedicineSearch').select2('close');
                $('#detailReceiveMedicineDropdown .select2-selection').trigger('focus');
            }
        }, true);

        $('#detailReceiveResetSearch').on('click', function() {
            $('#detailReceiveMedicineSearch').val('').trigger('change');
            $('#detailReceiveMedicineDropdown .select2-selection').trigger('focus');
        });
        $('#penerimaanModalDetail').on('hide.bs.modal', function() {
            $('#detailReceiveMedicineSearch').select2('close');
        });

        function filterReceiptDetailItems() {
            const selectedId = String($('#detailReceiveMedicineSearch').val() || '');
            const rows = $('#detailReceiveTable tbody tr');
            let visible = 0;
            rows.each(function() {
                const row = $(this);
                const matches = !selectedId || row.attr('data-medicine-id') === selectedId;
                row.toggleClass('d-none', !matches);
                if (matches) visible++;
            });
            $('#detailReceiveResetSearch').prop('disabled', !selectedId);
            $('#detailReceiveFilterCount').text(`Menampilkan ${formatDecimal(visible)} dari ${formatDecimal(rows.length)} item${selectedId ? ' · sesuai obat terpilih' : ''}`);
        }

        function renderReceiptDetailItems(details) {
            const medicines = new Map();
            const rows = details.map(function(item, index) {
                const medicineId = String(item.obat_id ?? item.obat?.id ?? `row-${index}`);
                const name = item.obat?.nama_obat || '-';
                const code = item.obat?.kode_obat || '-';
                const medicine = medicines.get(medicineId) || { name, code, batches: 0 };
                medicine.batches++;
                medicines.set(medicineId, medicine);
                const conversion = Number(item.konversi_satuan || item.purchase_order_detail?.satuan_konversi?.konversi || 1) || 1;
                const purchaseUnit = item.satuan_beli || item.purchase_order_detail?.satuan_konversi?.satuan?.nama || '-';
                const stockUnit = item.satuan_stok || item.obat?.satuan?.nama || 'satuan stok';
                const qtyStock = Number(item.qty_diterima_stok ?? (Number(item.qty_diterima || 0) * conversion)) || 0;
                const discounts = [item.diskon_1 ?? item.diskon ?? 0, item.diskon_2 ?? 0, item.diskon_3 ?? 0];
                return `
                    <tr data-medicine-id="${escapeHtml(medicineId)}">
                        <td data-mobile-label="Obat"><strong>${escapeHtml(name)}</strong><small>${escapeHtml(code)}</small></td>
                        <td data-mobile-label="Qty Diterima"><strong>${formatDecimal(item.qty_diterima)} ${escapeHtml(purchaseUnit)}</strong><small>${formatDecimal(qtyStock)} ${escapeHtml(stockUnit)}</small></td>
                        <td data-mobile-label="Batch / Kedaluwarsa"><strong>${escapeHtml(item.no_batch || '-')}</strong><small>ED ${escapeHtml(formatDateDisplay(item.expired_date))}</small></td>
                        <td data-mobile-label="Harga Beli"><strong>${formatRupiah(item.harga_beli)}</strong><small>HPP stok ${formatRupiah(item.harga_beli_stok)}/${escapeHtml(stockUnit)}<br>Biaya lain tidak masuk HPP</small></td>
                        <td data-mobile-label="Diskon 1 / 2 / 3"><div class="receipt-detail-discounts">${discounts.map((discount, i) => `<span title="Diskon ${i + 1}">${formatDecimal(discount)}%</span>`).join('')}</div><small>${formatRupiah(item.nilai_diskon)}</small></td>
                        <td data-mobile-label="PPN"><strong>${formatDecimal(item.ppn)}%</strong><small>${formatRupiah(item.nilai_ppn)}</small></td>
                        <td data-mobile-label="Total"><strong class="receipt-detail-line-total">${formatRupiah(item.total)}</strong></td>
                    </tr>`;
            });
            $('#detailReceiveTable tbody').html(rows.join(''));
            const options = [...medicines.entries()]
                .sort((a, b) => a[1].name.localeCompare(b[1].name, 'id-ID'))
                .map(([id, medicine]) => `<option value="${escapeHtml(id)}">${escapeHtml(medicine.name)} (${escapeHtml(medicine.code)}) · ${medicine.batches} item</option>`);
            $('#detailReceiveMedicineSearch').html('<option value=""></option>' + options.join(''))
                .val('').prop('disabled', !details.length).trigger('change');
            $('#detailReceiveItemCount').text(formatDecimal(details.length));
            $('#detailReceiveEmpty').prop('hidden', details.length > 0);
            $('#detailReceiveTable').prop('hidden', !details.length);
        }

        window.lihatPenerimaan = function(id) {
            $.get('{{ route("penerimaan.show", ":id") }}'.replace(':id', id), function(response) {
                let header = response.header;
                let meta = statusMeta(header.status);

                $('#detailReceiveStatus')
                    .removeClass('is-draft is-approved is-rejected')
                    .addClass(meta.className)
                    .html(`<i class="mdi ${meta.icon}"></i> ${meta.label}`);
                $('#detailNomorPenerimaan').text(header.nomor_penerimaan);
                $('#detailNoPo').text(header.purchase_order?.no_po || '-');
                $('#detailSupplier').text(header.distributor?.nama || '-');
                $('#detailTanggalTerima').text(formatDateDisplay(header.tanggal_penerimaan));
                $('#detailNomorFaktur').text(header.nomor_faktur || '-');
                $('#detailTanggalFaktur').text(formatDateDisplay(header.tanggal_faktur));
                $('#detailTanggalJatuhTempo').text(formatDateDisplay(header.tanggal_jatuh_tempo));
                $('#detailStatusPembayaran').text(paymentStatusLabel(header.status_pembayaran))
                    .toggleClass('is-paid', header.status_pembayaran === 'lunas')
                    .toggleClass('is-partial', header.status_pembayaran === 'sebagian');
                $('#detailInvoiceSubtotal').text(formatRupiah(header.subtotal));
                $('#detailInvoiceDiskon, #detailTotalDiscount').text(formatRupiah(header.diskon ?? header.total_diskon));
                $('#detailInvoicePajak, #detailTotalPpn').text(formatRupiah(header.pajak ?? header.total_ppn));
                $('#detailInvoiceBiayaLain').text(formatRupiah(header.biaya_lain));
                $('#detailSupplierCompensationDiscount').text(formatRupiah(header.supplier_compensation_discount));
                $('#detailTotalFaktur').text(formatRupiah(header.total_faktur ?? header.grand_total));
                $('#detailPayableTotal').text(formatRupiah(Math.max(
                    0,
                    Number(header.total_faktur ?? header.grand_total ?? 0) - Number(header.supplier_compensation_discount || 0)
                )));
                $('#detailJumlahDibayar').text(formatRupiah(header.jumlah_dibayar));
                $('#detailSisaHutang').text(formatRupiah(header.sisa_hutang));
                $('#detailNomorSuratJalan').text(header.nomor_surat_jalan || '-');
                $('#detailDiskonUntuk').text(
                    header.diskon_untuk === 'pasien'
                        ? 'Diberikan ke Pasien'
                        : (header.diskon_untuk === 'apotek' ? 'Diambil Apotek' : '-')
                );
                $('#detailCatatan').text(header.catatan || '-');
                $('#detailGrandTotal').text(formatRupiah(header.total_faktur ?? header.grand_total));
                $('#detailPrintPenerimaan').attr(
                    'href',
                    '{{ route("penerimaan.print", ":id") }}'.replace(':id', header.id)
                );

                renderReceiptDetailItems(header.details || []);

                $('#penerimaanModalDetail').modal('show');
            }).fail(function(xhr) {
                Swal.fire('Gagal', xhr.responseJSON?.message || 'Detail penerimaan tidak bisa dimuat.', 'error');
            });
        };

        function receiptSellingPrice(item, choice) {
            if (choice?.mode !== 'manual') {
                return { mode: 'margin', price: Number(item.harga_jual), total: Number(item.total_harga_jual), valid: true };
            }

            const rawPrice = String(choice.harga_jual ?? '').trim();
            const price = Number(rawPrice);
            const valid = rawPrice !== '' && Number.isFinite(price) && price >= 0 && price <= 9999999999999.99;
            return {
                mode: 'manual', price: valid ? roundMoney(price) : 0,
                total: valid ? roundMoney(roundMoney(price) * Number(item.qty_satuan_terkecil)) : 0, valid
            };
        }

        function collectReceiptSellingPriceChoices(container) {
            const choices = {};
            container.find('.receive-selling-mode').each(function() {
                const row = $(this).closest('tr');
                choices[row.data('detail-id')] = {
                    mode: this.value,
                    harga_jual: row.find('.receive-selling-manual').val()
                };
            });
            return choices;
        }

        function receiptSellingPricePayload(preview, choices) {
            if (preview.header?.jenis_pembelian !== 'urgent') return {};

            return { selling_prices: (preview.details || []).map(function(item) {
                const selected = receiptSellingPrice(item, choices[item.detail_id]);
                if (!selected.valid) throw new Error(`Isi harga jual manual yang valid untuk ${item.nama_obat}.`);
                return {
                    detail_id: item.detail_id, mode: selected.mode,
                    ...(selected.mode === 'manual' ? { harga_jual: selected.price } : {})
                };
            }) };
        }

        function renderHargaJualPreview(preview, priceChoices = {}) {
            let header = preview.header || {};
            let details = preview.details || [];
            const isUrgent = header.jenis_pembelian === 'urgent';
            let missingMargin = Number(preview.summary?.missing_margin_count || 0);
            let discountForPatient = header.diskon_untuk === 'pasien';
            let totalPurchase = details.reduce((total, item) => total + Number(item.total_harga_beli_include_ppn || item.total_harga_beli || 0), 0);
            let totalSelling = details.reduce((total, item) => total + receiptSellingPrice(item, isUrgent ? priceChoices[item.detail_id] : null).total, 0);
            let totalStockQty = details.reduce((total, item) => total + Number(item.qty_satuan_terkecil || 0), 0);
            const detailsOpenAttribute = window.matchMedia('(min-width: 768px)').matches ? ' open' : '';
            let discountExplanation = discountForPatient
                ? 'Diskon diberikan ke pasien: harga beli stok dan dasar harga jual sudah menggunakan harga setelah diskon.'
                : 'Diskon diambil apotek: harga beli stok dan dasar harga jual tetap menggunakan harga sebelum diskon.';
            const marginLevelLabels = {
                sub_golongan: 'Sub Golongan',
                main_golongan: 'Main Golongan',
                golongan: 'Golongan'
            };
            let rows = details.map(function(item) {
                const selected = receiptSellingPrice(item, isUrgent ? priceChoices[item.detail_id] : null);
                const manual = selected.mode === 'manual';
                const manualValue = priceChoices[item.detail_id]?.harga_jual ?? item.harga_jual;
                const marginLevel = marginLevelLabels[item.margin_tingkat] || 'Margin';
                const marginReference = item.margin_reference || '';
                let marginBadge = item.has_margin
                    ? `<span class="badge bg-success bg-opacity-10 text-success">${escapeHtml(marginLevel)}</span>`
                    : '<span class="badge bg-warning bg-opacity-10 text-warning">Faktor 1</span>';

                return `
                    <tr data-detail-id="${escapeHtml(item.detail_id)}">
                        <td class="text-start" data-mobile-label="Obat">
                            <strong>${escapeHtml(item.nama_obat)}</strong>
                            <small class="d-block text-muted">${escapeHtml(item.kode_obat)} - ${escapeHtml(item.golongan)}</small>
                        </td>
                        <td class="text-end" data-mobile-label="Total beli + PPN">
                            <strong>${formatRupiah(item.total_harga_beli_include_ppn || item.total_harga_beli)}</strong>
                            <small class="d-block text-muted">${formatDecimal(item.qty_diterima, 0, 2)} ${escapeHtml(item.satuan_beli)} x ${formatRupiah(item.harga_beli)}</small>
                            <small class="d-block text-muted">Sudah termasuk PPN</small>
                            <small class="d-block text-muted">HPP stok ${formatRupiah(item.harga_beli_stok)}/${escapeHtml(item.satuan_terkecil)} (tanpa biaya lain)</small>
                            <small class="d-block text-muted">Dasar margin incl. PPN ${formatRupiah(item.harga_beli_satuan_terkecil)}/${escapeHtml(item.satuan_terkecil)}</small>
                        </td>
                        <td class="text-end" data-mobile-label="Biaya lain">
                            <strong>${formatRupiah(item.alokasi_biaya_lain)}</strong>
                            <small class="d-block text-muted">${formatRupiah(item.biaya_lain_satuan_beli)}/${escapeHtml(item.satuan_beli)}</small>
                            <small class="d-block text-muted">${formatRupiah(item.biaya_lain_satuan_stok)}/${escapeHtml(item.satuan_terkecil)}</small>
                        </td>
                        <td class="text-end" data-mobile-label="Qty terkecil">
                            <strong>${formatDecimal(item.qty_satuan_terkecil, 0, 2)}</strong>
                            <small class="d-block text-muted">${escapeHtml(item.satuan_terkecil)}</small>
                            <small class="d-block text-muted">Konversi ${formatDecimal(item.konversi_satuan, 0, 2)}</small>
                        </td>
                        <td class="text-center" data-mobile-label="PPN">
                            <span class="d-block">${formatDecimal(item.ppn, 0, 2)}%</span>
                            <small class="text-muted">Include total</small>
                        </td>
                        <td class="text-center" data-mobile-label="Faktor">
                            <span class="d-block">${formatDecimal(item.faktor_jual, 3, 3)}</span>
                            ${marginBadge}
                            ${marginReference ? `<small class="d-block text-muted">${escapeHtml(marginReference)}</small>` : ''}
                        </td>
                        <td class="text-end" data-mobile-label="Diskon">
                            <span class="d-block">D1 ${formatDecimal(item.diskon_1, 0, 2)}% · D2 ${formatDecimal(item.diskon_2, 0, 2)}% · D3 ${formatDecimal(item.diskon_3, 0, 2)}%</span>
                            <small class="d-block text-muted">Efektif ${formatDecimal(item.diskon, 0, 2)}%</small>
                            <small class="text-muted">${formatRupiah(item.nilai_diskon_beli || item.nilai_diskon_jual)}</small>
                            <small class="d-block text-muted">${discountForPatient ? 'Masuk HPP stok' : 'Menjadi margin apotek'}</small>
                        </td>
                        <td class="text-end" data-mobile-label="Harga jual">
                            ${isUrgent ? `
                                <div class="receive-selling-controls">
                                    <label class="visually-hidden" for="receiveSellingMode${escapeHtml(item.detail_id)}">Sumber harga jual ${escapeHtml(item.nama_obat)}</label>
                                    <select id="receiveSellingMode${escapeHtml(item.detail_id)}" class="form-select form-select-sm receive-selling-mode">
                                        <option value="margin"${manual ? '' : ' selected'}>Ikuti margin</option>
                                        <option value="manual"${manual ? ' selected' : ''}>Isi manual</option>
                                    </select>
                                    <label class="visually-hidden" for="receiveSellingManual${escapeHtml(item.detail_id)}">Harga jual manual ${escapeHtml(item.nama_obat)} per ${escapeHtml(item.satuan_terkecil)}</label>
                                    <input id="receiveSellingManual${escapeHtml(item.detail_id)}" type="number" inputmode="decimal" min="0" max="9999999999999.99" step="0.01"
                                        class="form-control form-control-sm receive-selling-manual${manual ? '' : ' d-none'}"
                                        value="${escapeHtml(manualValue)}"${manual ? ' required' : ' disabled'}>
                                </div>
                            ` : ''}
                            <strong class="receive-selling-price${manual ? ' d-none' : ''}">${formatRupiah(selected.price)}</strong>
                            <small class="d-block text-muted">/${escapeHtml(item.satuan_terkecil)}</small>
                            <small class="d-block text-muted receive-selling-total">${selected.valid ? `Total ${formatRupiah(selected.total)}` : 'Lengkapi harga jual manual'}</small>
                            <small class="d-block text-muted receive-selling-note">${manual ? 'Harga final diisi manual' : 'Termasuk alokasi biaya lain'}</small>
                            ${isUrgent ? `<small class="d-block text-muted">Acuan margin ${formatRupiah(item.harga_jual)}</small>` : ''}
                        </td>
                    </tr>
                `;
            }).join('');

            if (!rows) {
                rows = `
                    <tr>
                            <td colspan="8" class="receive-posting-empty text-center text-muted py-4">Tidak ada detail harga jual.</td>
                    </tr>
                `;
            }

            return `
                <div class="receive-selling-preview">
                    <div class="receive-posting-document-head">
                        <div>
                            <span class="receive-posting-eyebrow">Preview harga jual final</span>
                            <strong>${escapeHtml(header.nomor_penerimaan || '-')}</strong>
                            <small><i class="mdi mdi-file-document-outline"></i>${escapeHtml(header.no_po || '-')}<i class="mdi mdi-circle-small"></i>${escapeHtml(header.supplier || '-')}</small>
                        </div>
                        <span class="receive-posting-ready"><i class="mdi mdi-check-decagram"></i> Siap diposting</span>
                    </div>

                    <div class="receive-posting-summary" aria-label="Ringkasan posting penerimaan">
                        <article>
                            <span><i class="mdi mdi-package-variant-closed"></i> Item</span>
                            <strong>${details.length.toLocaleString('id-ID')}</strong>
                            <small>baris obat</small>
                        </article>
                        <article>
                            <span><i class="mdi mdi-counter"></i> Qty stok</span>
                            <strong>${formatDecimal(totalStockQty, 0, 2)}</strong>
                            <small>satuan terkecil</small>
                        </article>
                        <article>
                            <span><i class="mdi mdi-cart-arrow-down"></i> Nilai beli</span>
                            <strong>${formatRupiah(totalPurchase)}</strong>
                            <small>sudah termasuk PPN</small>
                        </article>
                        <article class="is-highlight">
                            <span><i class="mdi mdi-tag-text-outline"></i> Estimasi jual</span>
                            <strong id="receiveSellingEstimatedTotal">${formatRupiah(totalSelling)}</strong>
                            <small>${isUrgent ? 'sesuai pilihan harga jual' : 'termasuk biaya lain'}</small>
                        </article>
                    </div>

                    <div class="receive-posting-policy ${discountForPatient ? 'is-patient' : 'is-pharmacy'}">
                        <span class="receive-posting-policy-icon"><i class="mdi ${discountForPatient ? 'mdi-account-heart-outline' : 'mdi-storefront-outline'}"></i></span>
                        <div>
                            <small>Kebijakan diskon aktif</small>
                            <strong>${escapeHtml(header.diskon_untuk_label || '-')}</strong>
                            <p>${escapeHtml(discountExplanation)} Biaya lain ${formatRupiah(header.biaya_lain)} dialokasikan proporsional dan ditambahkan ke harga jual${isUrgent ? ' yang mengikuti margin. Harga manual adalah harga final per satuan terkecil' : ''}.</p>
                        </div>
                    </div>

                    ${missingMargin > 0 ? `
                        <div class="receive-posting-warning" role="alert">
                            <i class="mdi mdi-alert-outline"></i>
                            <div><strong>${missingMargin} item belum memiliki margin aktif</strong><span>Sistem akan memakai faktor 1.000. Periksa rincian sebelum melanjutkan.</span></div>
                        </div>
                    ` : ''}

                    ${isUrgent ? '<p class="receive-selling-hint">Pilih Ikuti margin atau Isi manual pada setiap item. Harga manual adalah harga final per satuan stok terkecil, sudah termasuk biaya lain.</p>' : ''}
                    <details class="receive-posting-details"${isUrgent ? ' open' : detailsOpenAttribute}>
                        <summary>
                            <span><i class="mdi mdi-format-list-bulleted-square"></i><span><strong>Rincian pembentukan harga</strong><small>Audit HPP, diskon, margin, dan harga jual per item</small></span></span>
                            <span class="receive-posting-details-meta">${details.length} baris <i class="mdi mdi-chevron-down"></i></span>
                        </summary>
                        <div class="receive-posting-table-shell" role="region" aria-label="Rincian harga jual, geser ke kiri atau kanan untuk melihat seluruh kolom" tabindex="0">
                            <table class="receive-posting-table">
                                <thead>
                                    <tr>
                                        <th>Obat</th>
                                        <th class="text-end">Total beli + PPN</th>
                                        <th class="text-end">Biaya lain</th>
                                        <th class="text-end">Qty terkecil</th>
                                        <th class="text-center">PPN</th>
                                        <th class="text-center">Faktor</th>
                                        <th class="text-end">Diskon</th>
                                        <th class="text-end">Harga jual</th>
                                    </tr>
                                </thead>
                                <tbody>${rows}</tbody>
                            </table>
                        </div>
                    </details>
                </div>
            `;
        }

        function renderDiscountRecipientChoice(preview) {
            const paid = Number(preview.header?.jumlah_dibayar || 0);
            const paymentOptions = Object.entries(preview.payment_methods || {})
                .map(([value, label]) => `<option value="${escapeHtml(value)}">${escapeHtml(label)}</option>`)
                .join('');
            const paymentSection = paid > 0 ? `
                <section class="receive-posting-payment" id="receiveInitialPaymentFields">
                    <div class="receive-posting-section-head">
                        <span class="receive-posting-section-icon is-money"><i class="mdi mdi-wallet-outline"></i></span>
                        <div>
                            <strong>Catat pembayaran awal</strong>
                            <small>Jurnal pengeluaran dibuat otomatis saat penerimaan diposting.</small>
                        </div>
                        <span class="receive-posting-payment-amount">${formatRupiah(paid)}</span>
                    </div>
                    <div class="receive-posting-payment-grid">
                        <div class="receive-posting-field">
                            <label for="receivePaymentMethod">Metode pembayaran <span>*</span></label>
                            <div class="receive-posting-control"><i class="mdi mdi-credit-card-outline"></i><select class="form-select" id="receivePaymentMethod" required><option value="">Pilih metode</option>${paymentOptions}</select></div>
                        </div>
                        <div class="receive-posting-field">
                            <label for="receivePaymentOccurredAt">Waktu pembayaran <span>*</span></label>
                            <div class="receive-posting-control"><i class="mdi mdi-calendar-clock-outline"></i><input type="datetime-local" class="form-control" id="receivePaymentOccurredAt" value="${moment().format('YYYY-MM-DDTHH:mm')}" required></div>
                        </div>
                        <div class="receive-posting-field">
                            <label for="receivePaymentReference">Nomor referensi</label>
                            <div class="receive-posting-control"><i class="mdi mdi-receipt-text-outline"></i><input type="text" class="form-control" id="receivePaymentReference" maxlength="120" placeholder="Nomor transfer / bukti bayar"></div>
                        </div>
                    </div>
                    <div class="receive-posting-payment-note"><i class="mdi mdi-information-outline"></i> Faktur ${escapeHtml(preview.header?.nomor_faktur || '-')} akan terhubung ke modul Keuangan.</div>
                </section>
            ` : '';

            return `
                <div class="receive-posting-shell">
                    <div class="receive-posting-intro">
                        <span class="receive-posting-intro-icon"><i class="mdi mdi-shield-check-outline"></i></span>
                        <div>
                            <strong>Langkah terakhir sebelum stok diperbarui</strong>
                            <p>Tentukan penerima manfaat diskon, audit harga jual batch, lalu konfirmasi posting.</p>
                        </div>
                        <span class="receive-posting-draft-pill"><i class="mdi mdi-file-clock-outline"></i> Draft</span>
                    </div>

                    <div class="receive-posting-steps" aria-label="Tahapan posting penerimaan">
                        <span class="is-done"><i class="mdi mdi-check"></i><b>Data tervalidasi</b></span>
                        <i class="mdi mdi-chevron-right"></i>
                        <span class="is-active"><b>Atur diskon</b></span>
                        <i class="mdi mdi-chevron-right"></i>
                        <span><b>Posting stok</b></span>
                    </div>

                    <section class="receive-posting-choice-section">
                        <div class="receive-posting-section-head">
                            <span class="receive-posting-section-icon"><i class="mdi mdi-sale-outline"></i></span>
                            <div>
                                <strong>Siapa yang menerima manfaat diskon?</strong>
                                <small>Pilihan ini langsung memperbarui HPP dan preview harga jual.</small>
                            </div>
                            <span class="receive-posting-required">Wajib dipilih</span>
                        </div>
                        <div class="receive-posting-choice-grid" role="radiogroup" aria-label="Penerima manfaat diskon">
                            <label class="receive-posting-choice is-selected" for="discountRecipientPatient">
                                <input class="visually-hidden" type="radio" name="receive_discount_recipient" id="discountRecipientPatient" value="pasien" checked>
                                <span class="receive-posting-choice-icon is-patient"><i class="mdi mdi-account-heart-outline"></i></span>
                                <span class="receive-posting-choice-copy"><small>Opsi pelayanan</small><strong>Untuk Pasien</strong><span>HPP stok memakai harga beli setelah diskon, sehingga manfaat diteruskan ke pasien.</span></span>
                                <span class="receive-posting-choice-check"><i class="mdi mdi-check"></i></span>
                            </label>
                            <label class="receive-posting-choice" for="discountRecipientPharmacy">
                                <input class="visually-hidden" type="radio" name="receive_discount_recipient" id="discountRecipientPharmacy" value="apotek">
                                <span class="receive-posting-choice-icon is-pharmacy"><i class="mdi mdi-storefront-outline"></i></span>
                                <span class="receive-posting-choice-copy"><small>Opsi bisnis</small><strong>Untuk Apotek</strong><span>HPP tetap memakai harga sebelum diskon; selisihnya menjadi margin apotek.</span></span>
                                <span class="receive-posting-choice-check"><i class="mdi mdi-check"></i></span>
                            </label>
                        </div>
                    </section>

                    ${paymentSection}

                    <div id="receiveSellingPreviewContent" class="receive-posting-preview" aria-live="polite">${renderHargaJualPreview(preview)}</div>

                    <label class="receive-posting-agreement" for="receivePostingAgreement">
                        <input type="checkbox" id="receivePostingAgreement">
                        <span class="receive-posting-agreement-box"><i class="mdi mdi-check"></i></span>
                        <span>
                            <strong>Saya sudah memeriksa data penerimaan dan harga jual.</strong>
                            <small>Posting akan menambah stok batch, menyimpan harga jual, dan mencatat pembayaran awal bila ada.</small>
                        </span>
                    </label>
                </div>
            `;
        }

        function submitPostPenerimaan(id, payload) {
            Swal.fire({
                title: 'Sedang memposting penerimaan',
                html: '<div class="receive-posting-progress"><span><i class="mdi mdi-database-sync-outline"></i></span><strong>Memperbarui stok dan harga jual batch...</strong><small>Mohon tunggu, jangan tutup halaman ini.</small></div>',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                customClass: {
                    popup: 'receive-posting-status-popup',
                    title: 'receive-posting-status-title',
                    htmlContainer: 'receive-posting-status-html'
                },
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            $.ajax({
                url: '{{ route("penerimaan.post", ":id") }}'.replace(':id', id),
                type: 'PUT',
                data: payload,
                success: function(response) {
                    PenerimaanTable.ajax.reload(null, false);
                    Swal.fire({
                        icon: 'success',
                        title: 'Penerimaan berhasil diposting',
                        text: response.message,
                        confirmButtonText: 'Selesai',
                        confirmButtonColor: '#0f766e'
                    });
                },
                error: function(xhr) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Posting belum berhasil',
                        text: xhr.responseJSON?.message || 'Penerimaan gagal diposting.',
                        confirmButtonText: 'Tutup',
                        confirmButtonColor: '#dc2626'
                    });
                }
            });
        }

        window.postPenerimaan = function(id) {
            const previewUrl = '{{ route("penerimaan.hargaJualPreview", ":id") }}'.replace(':id', id);

            Swal.fire({
                title: 'Menyiapkan preview posting',
                html: '<div class="receive-posting-progress"><span><i class="mdi mdi-calculator-variant-outline"></i></span><strong>Menghitung HPP, margin, dan harga jual...</strong><small>Data terbaru sedang disiapkan.</small></div>',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                customClass: {
                    popup: 'receive-posting-status-popup',
                    title: 'receive-posting-status-title',
                    htmlContainer: 'receive-posting-status-html'
                },
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            $.get(previewUrl, { diskon_untuk: 'pasien' }, function(preview) {
                let currentPreview = preview;
                let priceChoices = {};
                let previewIsLoading = false;
                Swal.fire({
                    title: 'Finalisasi & Posting Penerimaan',
                    html: renderDiscountRecipientChoice(preview),
                    width: '76rem',
                    showCancelButton: true,
                    showCloseButton: true,
                    buttonsStyling: false,
                    reverseButtons: true,
                    confirmButtonText: '<i class="mdi mdi-database-check-outline"></i><span>Posting Penerimaan</span>',
                    cancelButtonText: 'Periksa Lagi',
                    focusConfirm: false,
                    allowOutsideClick: false,
                    customClass: {
                        container: 'receive-posting-container',
                        popup: 'receive-posting-popup',
                        title: 'receive-posting-title',
                        htmlContainer: 'receive-posting-html',
                        actions: 'receive-posting-actions',
                        confirmButton: 'receive-posting-confirm',
                        cancelButton: 'receive-posting-cancel',
                        closeButton: 'receive-posting-close',
                        validationMessage: 'receive-posting-validation'
                    },
                    didOpen: function() {
                        const container = $(Swal.getHtmlContainer());
                        const confirmButton = Swal.getConfirmButton();
                        let previewRequest = null;
                        let activeDiscount = 'pasien';

                        const updateConfirmAvailability = function() {
                            confirmButton.disabled = previewIsLoading || !container.find('#receivePostingAgreement').is(':checked');
                        };

                        const updateChoiceState = function() {
                            container.find('.receive-posting-choice').removeClass('is-selected').attr('aria-checked', 'false');
                            container.find('input[name="receive_discount_recipient"]:checked').closest('.receive-posting-choice').addClass('is-selected').attr('aria-checked', 'true');
                        };

                        updateChoiceState();
                        updateConfirmAvailability();

                        container.on('change', '#receivePostingAgreement', function() {
                            container.find('.receive-posting-agreement').toggleClass('is-checked', this.checked);
                            updateConfirmAvailability();
                        });

                        container.on('input change', '.receive-selling-mode, .receive-selling-manual', function() {
                            priceChoices = collectReceiptSellingPriceChoices(container);

                            if ($(this).hasClass('receive-selling-mode')) {
                                container.find('#receiveSellingPreviewContent').html(renderHargaJualPreview(currentPreview, priceChoices));
                            } else {
                                const row = $(this).closest('tr');
                                const item = currentPreview.details.find(item => Number(item.detail_id) === Number(row.data('detail-id')));
                                const selected = receiptSellingPrice(item, priceChoices[item.detail_id]);
                                $(this).toggleClass('is-invalid', !selected.valid).attr('aria-invalid', String(!selected.valid));
                                row.find('.receive-selling-total').text(selected.valid ? `Total ${formatRupiah(selected.total)}` : 'Lengkapi harga jual manual');
                                const total = currentPreview.details.reduce((sum, item) => sum + receiptSellingPrice(item, priceChoices[item.detail_id]).total, 0);
                                container.find('#receiveSellingEstimatedTotal').text(formatRupiah(total));
                            }

                            Swal.resetValidationMessage();
                            container.find('#receivePostingAgreement').prop('checked', false).trigger('change');
                        });

                        container.on('change', 'input[name="receive_discount_recipient"]', function() {
                            const diskonUntuk = this.value;
                            const previewContainer = container.find('#receiveSellingPreviewContent');
                            priceChoices = collectReceiptSellingPriceChoices(container);
                            container.find('#receivePostingAgreement').prop('checked', false).trigger('change');

                            if (previewRequest) previewRequest.abort();

                            updateChoiceState();
                            previewIsLoading = true;
                            previewContainer.addClass('is-loading').attr('aria-busy', 'true');
                            updateConfirmAvailability();
                            Swal.resetValidationMessage();

                            previewRequest = $.get(previewUrl, { diskon_untuk: diskonUntuk })
                                .done(function(updatedPreview) {
                                    activeDiscount = diskonUntuk;
                                    currentPreview = updatedPreview;
                                    previewContainer.html(renderHargaJualPreview(updatedPreview, priceChoices));
                                })
                                .fail(function(xhr) {
                                    if (xhr.statusText === 'abort') return;
                                    container.find(`input[name="receive_discount_recipient"][value="${activeDiscount}"]`).prop('checked', true);
                                    updateChoiceState();
                                    Swal.showValidationMessage(xhr.responseJSON?.message || 'Preview harga jual gagal diperbarui.');
                                })
                                .always(function(_response, status) {
                                    if (status === 'abort') return;
                                    previewIsLoading = false;
                                    previewContainer.removeClass('is-loading').attr('aria-busy', 'false');
                                    updateConfirmAvailability();
                                });
                        });
                    },
                    preConfirm: function() {
                        const container = $(Swal.getHtmlContainer());
                        const diskonUntuk = container.find('input[name="receive_discount_recipient"]:checked').val();

                        if (previewIsLoading) {
                            Swal.showValidationMessage('Tunggu perhitungan harga jual selesai.');
                            return false;
                        }

                        if (!diskonUntuk) {
                            Swal.showValidationMessage('Pilih diskon diberikan ke pasien atau diambil apotek.');
                            return false;
                        }

                        if (!container.find('#receivePostingAgreement').is(':checked')) {
                            Swal.showValidationMessage('Centang konfirmasi setelah Anda selesai memeriksa data.');
                            return false;
                        }

                        const paid = Number(preview.header?.jumlah_dibayar || 0);
                        const paymentMethod = container.find('#receivePaymentMethod').val();
                        const paymentOccurredAt = container.find('#receivePaymentOccurredAt').val();

                        if (paid > 0 && !paymentMethod) {
                            Swal.showValidationMessage('Pilih metode pembayaran faktur.');
                            return false;
                        }

                        if (paid > 0 && !paymentOccurredAt) {
                            Swal.showValidationMessage('Isi waktu pembayaran faktur.');
                            return false;
                        }

                        let sellingPricePayload;
                        try {
                            sellingPricePayload = receiptSellingPricePayload(currentPreview, collectReceiptSellingPriceChoices(container));
                        } catch (error) {
                            Swal.showValidationMessage(error.message);
                            return false;
                        }

                        return {
                            ...sellingPricePayload,
                            diskon_untuk: diskonUntuk,
                            payment_method: paymentMethod || '',
                            payment_occurred_at: paymentOccurredAt || '',
                            payment_reference_no: container.find('#receivePaymentReference').val() || ''
                        };
                    }
                }).then(function(result) {
                    if (!result.isConfirmed) return;

                    submitPostPenerimaan(id, result.value);
                });
            }).fail(function(xhr) {
                Swal.fire('Gagal', xhr.responseJSON?.message || 'Harga jual penerimaan gagal dimuat.', 'error');
            });
        };

        window.cancelPenerimaan = function(id) {
            Swal.fire({
                title: 'Batalkan penerimaan?',
                text: 'Jika sudah posted, stok akan dikurangi kembali.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, batalkan',
                cancelButtonText: 'Tutup'
            }).then(function(result) {
                if (!result.isConfirmed) return;

                $.ajax({
                    url: '{{ route("penerimaan.cancel", ":id") }}'.replace(':id', id),
                    type: 'PUT',
                    success: function(response) {
                        Swal.fire('Berhasil', response.message, 'success');
                        PenerimaanTable.ajax.reload(null, false);
                    },
                    error: function(xhr) {
                        Swal.fire('Gagal', xhr.responseJSON?.message || 'Penerimaan gagal dibatalkan.', 'error');
                    }
                });
            });
        };

        window.deletePenerimaan = function(id) {
            Swal.fire({
                title: 'Hapus draft penerimaan?',
                text: 'Draft akan dihapus permanen.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Batal'
            }).then(function(result) {
                if (!result.isConfirmed) return;

                $.ajax({
                    url: '{{ route("penerimaan.destroy", ":id") }}'.replace(':id', id),
                    type: 'DELETE',
                    success: function(response) {
                        Swal.fire('Berhasil', response.message, 'success');
                        PenerimaanTable.ajax.reload(null, false);
                    },
                    error: function(xhr) {
                        Swal.fire('Gagal', xhr.responseJSON?.message || 'Draft gagal dihapus.', 'error');
                    }
                });
            });
        };

        if (initialReceiptId) {
            window.lihatPenerimaan(initialReceiptId);
        }
    });
</script>
