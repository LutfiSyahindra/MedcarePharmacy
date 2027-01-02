        const discountForm = $('#stockDiscountForm');
        const discountPreviewButton = $('#stockDiscountPreviewButton');
        const discountApplyButton = $('#stockDiscountApplyButton');
        let discountPreviewToken = null;
        let discountRequest = null;
        let discountScopeVersion = 0;

        function stockDiscountScope() {
            return {
                branch_id: $('#stockDiscountBranch').val(),
                tingkat: $('#stockDiscountLevel').val(),
                reference_ids: $('#stockDiscountReferences').val() || [],
                diskon_untuk: $('#stockDiscountRecipient').val(),
                alasan: $('#stockDiscountReason').val()?.trim() || ''
            };
        }

        function invalidateStockDiscountPreview() {
            discountScopeVersion++;
            discountPreviewToken = null;
            if (discountRequest) discountRequest.abort();
            discountRequest = null;
            discountApplyButton.prop('disabled', true);
            discountPreviewButton.prop('disabled', false);
            $('#stockDiscountPreview').addClass('d-none');
            $('#stockDiscountMessage').removeClass('text-danger text-success').text('Klik Pratinjau Perubahan untuk memeriksa batch dan harga sebelum menyimpan.');
        }

        function stockDiscountError(xhr) {
            return Object.values(xhr.responseJSON?.errors || {})[0]?.[0]
                || xhr.responseJSON?.message || 'Perubahan diskon gagal diproses.';
        }

        function stockDiscountPreviewRows(rows) {
            const labels = { pasien: 'Pasien', apotek: 'Apotek' };
            return rows.map(row => `<tr>
                <td><strong>${escapeHtml(row.nama_obat)}</strong><small class="d-block text-muted">${escapeHtml(row.kode_obat)}</small></td>
                <td>${escapeHtml(row.no_batch)}<small class="d-block text-muted">${escapeHtml(row.nomor_penerimaan)}</small></td>
                <td>${formatNumber(row.before.qty)} ${escapeHtml(row.satuan)}</td>
                <td>${escapeHtml(labels[row.before.diskon_untuk] || '-')}</td>
                <td><strong class="text-primary">${escapeHtml(labels[row.after.diskon_untuk] || '-')}</strong>${row.changed ? '' : '<small class="d-block text-muted">Sudah sesuai</small>'}</td>
                <td>${formatCurrency(row.before.harga_beli)} &rarr; <strong>${formatCurrency(row.after.harga_beli)}</strong></td>
                <td>${sellingUnitPrices({ selling_units: row.units_after, satuan: row.satuan })}
                    ${row.before.harga_jual !== row.after.harga_jual ? `<small class="d-block text-muted">Sebelumnya ${formatCurrency(row.before.harga_jual)}/${escapeHtml(row.satuan)}</small>` : ''}
                    ${row.manual_price ? '<small class="d-block text-muted">Harga manual dipertahankan</small>' : ''}
                </td>
            </tr>`).join('');
        }

        $('#stockDiscountReferences').select2({
            width: '100%', dropdownParent: $('#stockDiscountModal'),
            placeholder: 'Cari dan pilih barang atau kelompok',
            ajax: {
                url: '{{ route("stok.discount.references") }}', dataType: 'json', delay: 250,
                data: params => ({ tingkat: $('#stockDiscountLevel').val(), q: params.term || '' }),
                processResults: response => response
            }
        });

        $('#stockDiscountBranch, #stockDiscountReferences, #stockDiscountRecipient').on('change', invalidateStockDiscountPreview);
        $('#stockDiscountLevel').on('change', function() {
            $('#stockDiscountReferences').empty().trigger('change');
        });

        discountForm.on('submit', function(event) {
            event.preventDefault();
            invalidateStockDiscountPreview();
            const scope = stockDiscountScope();
            if (!scope.branch_id || !scope.diskon_untuk || !scope.reference_ids.length) {
                $('#stockDiscountMessage').addClass('text-danger').text('Pilih cabang, target barang/kelompok, dan penerima diskon.');
                return;
            }
            const requestVersion = discountScopeVersion;
            discountPreviewButton.prop('disabled', true);
            $('#stockDiscountMessage').text('Menyiapkan pratinjau stok dan harga...');
            discountRequest = $.ajax({ url: '{{ route("stok.discount.preview") }}', method: 'POST', data: scope })
                .done(function(response) {
                    if (requestVersion !== discountScopeVersion) return;
                    discountPreviewToken = response.preview_token;
                    $('#stockDiscountRows').html(stockDiscountPreviewRows(response.rows || []));
                    $('#stockDiscountPreview').toggleClass('d-none', !response.rows?.length);
                    const summary = response.summary || {};
                    $('#stockDiscountMessage').text(
                        summary.batch_count
                            ? `${formatNumber(summary.product_count)} barang, ${formatNumber(summary.batch_count)} batch. ${formatNumber(summary.changed_count)} batch akan diperbarui. ${formatNumber(summary.manual_price_count)} harga manual dipertahankan.`
                            : 'Tidak ada stok tersedia dari penerimaan terposting yang sesuai target.'
                    );
                    discountApplyButton.prop('disabled', !summary.changed_count);
                })
                .fail(function(xhr) {
                    if (requestVersion !== discountScopeVersion || xhr.statusText === 'abort') return;
                    $('#stockDiscountMessage').addClass('text-danger').text(stockDiscountError(xhr));
                })
                .always(function() {
                    if (requestVersion !== discountScopeVersion) return;
                    discountRequest = null;
                    discountPreviewButton.prop('disabled', false);
                });
        });

        discountApplyButton.on('click', function() {
            if (!discountPreviewToken) return;
            const data = { ...stockDiscountScope(), preview_token: discountPreviewToken };
            if (!data.alasan) {
                $('#stockDiscountMessage').addClass('text-danger').text('Isi alasan perubahan sebelum menyimpan.');
                $('#stockDiscountReason').trigger('focus');
                return;
            }
            const inputs = discountForm.find('input, select, textarea, button');
            inputs.prop('disabled', true);
            $('#stockDiscountMessage').removeClass('text-danger').text('Menyimpan perubahan diskon...');
            $.ajax({ url: '{{ route("stok.discount.apply") }}', method: 'PUT', data })
                .done(function(response) {
                    bootstrap.Modal.getInstance(document.getElementById('stockDiscountModal'))?.hide();
                    StockTable.ajax.reload(null, false);
                    BatchTable.ajax.reload(null, false);
                    RiwayatHargaTable.ajax.reload(null, false);
                    $('#stockDiscountReason').val('');
                    Swal.fire('Berhasil', response.message, 'success');
                    invalidateStockDiscountPreview();
                })
                .fail(function(xhr) {
                    const message = stockDiscountError(xhr);
                    invalidateStockDiscountPreview();
                    $('#stockDiscountMessage').addClass('text-danger').text(message);
                })
                .always(function() {
                    inputs.prop('disabled', false);
                    discountApplyButton.prop('disabled', true);
                });
        });
