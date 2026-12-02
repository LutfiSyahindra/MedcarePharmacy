        let purchaseCreateKind = 'purchase_order';

        function isUrgentPurchase() {
            return $('#purchaseKind').val() === 'urgent';
        }

        function setPurchaseKind(kind) {
            const urgent = kind === 'urgent';
            $('#purchaseKind').val(urgent ? 'urgent' : 'purchase_order');
            $('.purchase-distributor-field').toggleClass('d-none', urgent);
            DistributorSelect.prop('disabled', urgent).prop('required', !urgent);
            $('#purchasePharmacyField').toggleClass('d-none', !urgent);
            $('#purchasePharmacyName').prop('disabled', !urgent).prop('required', urgent);
            $('#pembelianModalLabel').text(urgent
                ? (editMode ? 'Edit Pembelian Mendesak' : 'Form Pembelian Mendesak')
                : (editMode ? 'Edit Purchase Order' : 'Form Purchase Order'));
            $('#purchaseFormSubtitle').text(urgent
                ? 'Catat apotek asal, tambahkan obat, lalu periksa total pembelian.'
                : 'Pilih distributor, tambahkan obat, lalu periksa total pesanan.');
            $('#purchaseInformationHint').text(urgent
                ? 'Isi nama apotek tempat membeli atau menempil barang. Kolom bertanda * wajib diisi.'
                : 'Mulai dengan memilih distributor. Kolom bertanda * wajib diisi.');
            $('#purchaseSourceNotice').toggleClass('is-urgent', urgent);
            $('#purchaseSourceIcon').attr('class', 'mdi ' + (urgent ? 'mdi-lightning-bolt-outline' : 'mdi-truck-outline'));
            $('#purchaseSourceTitle').text(urgent ? 'Pembelian Mendesak' : 'Purchase Order');
            $('#purchaseSourceDescription').text(urgent
                ? 'Membeli atau menempil dari apotek lain, bukan distributor atau subdistributor.'
                : 'Pemesanan ke distributor atau subdistributor.');
            updatePurchaseOrderNumberMode();
        }

        $('#purchaseTypeModal').on('show.bs.modal', function(event) {
            if (purchaseRecoveryStore.read()) {
                event.preventDefault();
                restorePurchaseRecovery();
                return;
            }
            $(this).find('[data-purchase-type]').prop('disabled', false);
        });

        $('#purchaseTypeModal').on('click', '[data-purchase-type]', function() {
            purchaseCreateKind = this.dataset.purchaseType;
            $('#purchaseTypeModal [data-purchase-type]').prop('disabled', true);
            $('#purchaseTypeModal').one('hidden.bs.modal', function() {
                $('#pembelianModal').modal('show');
            }).modal('hide');
        });
