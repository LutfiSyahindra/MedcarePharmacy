<?php

use App\Http\Controllers\Medcare\DashboardController;
use App\Http\Controllers\Medcare\MasterData\Distributor\DistributorController;
use App\Http\Controllers\Medcare\MasterData\Golongan\GolonganController;
use App\Http\Controllers\Medcare\MasterData\Golongan\MainGolonganController;
use App\Http\Controllers\Medcare\MasterData\Golongan\SubGolonganController;
use App\Http\Controllers\Medcare\MasterData\Kategori\KategoriController;
use App\Http\Controllers\Medcare\MasterData\Konversi\KonversiSatuanObatController;
use App\Http\Controllers\Medcare\MasterData\MasterObat\MasterObatController;
use App\Http\Controllers\Medcare\MasterData\Pabrikan\PabrikanController;
use App\Http\Controllers\Medcare\MasterData\Rak\RakController;
use App\Http\Controllers\Medcare\MasterData\Satuan\SatuanController;
use App\Http\Controllers\Medcare\MasterData\Sediaan\SediaanController;
use App\Http\Controllers\Medcare\Menu\AnalisisOmzet\RevenueAnalysisController;
use App\Http\Controllers\Medcare\Menu\AnalisisPengadaan\ProcurementAnalysisController;
use App\Http\Controllers\Medcare\Menu\AnalisisPersediaan\InventoryAnalysisController;
use App\Http\Controllers\Medcare\Menu\AnalisisProfitabilitas\ProfitabilityAnalysisController;
use App\Http\Controllers\Medcare\Menu\Dokumen\DocumentController;
use App\Http\Controllers\Medcare\Menu\Dokumen\LabelDocumentController;
use App\Http\Controllers\Medcare\Menu\Dokumen\ReceiptDocumentController;
use App\Http\Controllers\Medcare\Menu\Keuangan\FinanceController;
use App\Http\Controllers\Medcare\Menu\Laporan\InventoryReportController;
use App\Http\Controllers\Medcare\Menu\Laporan\PurchaseReportController;
use App\Http\Controllers\Medcare\Menu\Laporan\SalesReportController;
use App\Http\Controllers\Medcare\Menu\Pasien\PatientController;
use App\Http\Controllers\Medcare\Menu\PembelianDanPenerimaan\Faktur\FakturController;
use App\Http\Controllers\Medcare\Menu\PembelianDanPenerimaan\Pembelian\PembelianController;
use App\Http\Controllers\Medcare\Menu\PembelianDanPenerimaan\Penerimaan\PenerimaanController;
use App\Http\Controllers\Medcare\Menu\PembelianDanPenerimaan\ReturPembelian\ReturPembelianController;
use App\Http\Controllers\Medcare\Menu\Penjualan\CashierShiftController;
use App\Http\Controllers\Medcare\Menu\Penjualan\PenjualanPosController;
use App\Http\Controllers\Medcare\Menu\Penjualan\ReturPenjualanController;
use App\Http\Controllers\Medcare\Menu\Penjualan\SalesTargetController;
use App\Http\Controllers\Medcare\Menu\Stok\StockOpnameController;
use App\Http\Controllers\Medcare\Menu\Stok\StokController;
use App\Http\Controllers\Medcare\Menu\Stok\StockDiscountRecipientController;
use App\Http\Controllers\Medcare\Notifikasi\MainController;
use App\Http\Controllers\Medcare\Settings\ApotekProfile\ApotekProfileController;
use App\Http\Controllers\Medcare\Settings\Auth\PermissionsController;
use App\Http\Controllers\Medcare\Settings\Auth\RoleController;
use App\Http\Controllers\Medcare\Settings\Auth\RoleSettingController;
use App\Http\Controllers\Medcare\Settings\Auth\UsersController;
use App\Http\Controllers\Medcare\Settings\Branch\AssignBranchController;
use App\Http\Controllers\Medcare\Settings\Branch\BranchController;
use App\Http\Controllers\Medcare\Settings\Margin\MarginController;
use App\Http\Controllers\Medcare\Settings\Notification\NotificationSettingController;
use App\Http\Controllers\Medcare\Settings\PurchaseOrder\PurchaseOrderSettingController;
use App\Http\Controllers\Medcare\Settings\SuratPesanan\SuratPesananSettingController;
use App\Http\Controllers\ProfileController;
use App\Services\Menu\Dokumen\DocumentArchiveService;
use Illuminate\Support\Facades\Route;

Route::view('/', 'auth.login');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');
});

Route::middleware('auth')->group(function () {
    Route::get('/session/csrf-token', function (\Illuminate\Http\Request $request) {
        return response()->json([
            'token' => csrf_token(),
            'user_id' => $request->user()->id,
        ])->header('Cache-Control', 'no-store, private');
    })->name('session.csrf-token');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::prefix('medcare/menu/notifikasi')->group(function () {
        Route::get('/notifikasi/latest', [MainController::class, 'latest'])->name('notifikasi.latest');
        Route::get('/notifikasi', [MainController::class, 'index'])->name('notifikasi.SemuaNotifikasi');
        Route::post('/notifikasi/mark-all-read', [MainController::class, 'markAllRead'])->name('notifikasi.markAllRead');
        Route::get('/notifikasi/table', [MainController::class, 'table'])->name('notifikasi.table');
        Route::post('/notifikasi/readNotifikasi', [MainController::class, 'readNotifikasi'])->name('notifikasi.readNotifikasi');
    });

    Route::prefix('medcare/settings')->group(function () {
        // Profile Apotek
        Route::get('/profile-apotek', [ApotekProfileController::class, 'index'])->name('settings.apotek-profile.index');
        Route::put('/profile-apotek', [ApotekProfileController::class, 'update'])->name('settings.apotek-profile.update');

        // Users
        Route::get('/users', [UsersController::class, 'index'])->name('users.index');
        Route::get('/users/tableUsers', [UsersController::class, 'table'])->name('users.table');
        Route::put('/users/updateStatus', [UsersController::class, 'updateStatus'])->name('users.updateStatus');
        Route::get('/users/getBranches', [UsersController::class, 'getBranches'])->name('users.getBranches');
        Route::post('/users/store', [UsersController::class, 'store'])->name('users.store');
        Route::get('/users/{id}/edit', [UsersController::class, 'edit'])->name('users.edit');
        Route::put('/users/{id}/update', [UsersController::class, 'update'])->name('users.update');
        Route::delete('/users/{id}/delete', [UsersController::class, 'destroy'])->name('users.delete');
        Route::get('/users/dataRoles', [UsersController::class, 'dataRoles'])->name('users.dataRoles');
        Route::post('/users/assignRoles', [UsersController::class, 'assignRoles'])->name('users.assignRoles');
        Route::get('/users/{id}/getUserRoles', [UsersController::class, 'getUserRoles'])->name('users.getUserRoles');
        Route::get('/users/{id}/stock-opnames', [UsersController::class, 'stockOpnameTransactions'])->whereNumber('id')->name('users.stockOpnames');

        // Role
        Route::get('/roles', [RoleController::class, 'Role'])->name('roles.role');
        Route::get('/roles/tableRoles', [RoleController::class, 'table'])->name('roles.table');
        Route::post('/roles/store', [RoleController::class, 'store'])->name('roles.store');
        Route::get('/roles/{id}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('/roles/{id}/update', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{id}/delete', [RoleController::class, 'destroy'])->name('roles.delete');
        Route::get('/roles/dataPermissions', [RoleController::class, 'dataPermissions'])->name('roles.dataPermissions');
        Route::post('/roles/assignPermissions', [RoleController::class, 'assignPermissions'])->name('roles.assignPermissions');
        Route::get('/roles/{id}/getRolePermissions', [RoleController::class, 'getRolePermissions'])->name('roles.getRolePermissions');

        // Role access, approval, and notification scope
        Route::get('/role-setting', [RoleSettingController::class, 'index'])->name('settings.role-setting.index');
        Route::put('/role-setting', [RoleSettingController::class, 'update'])->name('settings.role-setting.update');

        // Permission
        Route::get('/permissions', [PermissionsController::class, 'Permissions'])->name('permissions.permissions');
        Route::get('/permissions/tablePermissions', [PermissionsController::class, 'table'])->name('permissions.table');
        Route::post('/permissions/store', [PermissionsController::class, 'store'])->name('permissions.store');
        Route::get('/permissions/{id}/edit', [PermissionsController::class, 'edit'])->name('permissions.edit');
        Route::put('/permissions/{id}/update', [PermissionsController::class, 'update'])->name('permissions.update');
        Route::delete('/permissions/{id}/delete', [PermissionsController::class, 'destroy'])->name('permissions.delete');

        // Branch
        Route::get('/branch', [BranchController::class, 'index'])->name('branch.index');
        Route::get('/branch/tableBranch', [BranchController::class, 'table'])->name('branch.table');
        Route::get('/branch/{id}/edit', [BranchController::class, 'edit'])->name('branch.edit');
        Route::post('/branch/store', [BranchController::class, 'store'])->name('branch.store');
        Route::put('/branch/{id}/update', [BranchController::class, 'update'])->name('branch.update');
        Route::put('/branch/updateStatus', [BranchController::class, 'updateStatus'])->name('branch.updateStatus');
        Route::delete('/branch/{id}/destroy', [BranchController::class, 'destroy'])->name('branch.destroy');

        // Assign Branch
        Route::get('/assignBranch', [AssignBranchController::class, 'assignBranch'])->name('assignBranch.assignBranch');
        Route::get('/assignBranch/tableAssignBranch', [AssignBranchController::class, 'table'])->name('assignBranch.table');
        Route::get('/assignBranch/getUser', [AssignBranchController::class, 'getUser'])->name('assignBranch.getUser');
        Route::post('/assignBranch/assign', [AssignBranchController::class, 'assign'])->name('assignBranch.assign');
        Route::get('/assignBranch/{branch}/getAssignedUsers', [AssignBranchController::class, 'getAssignedUsers'])->name('assignBranch.getAssignedUsers');

        // Notification configuration
        Route::get('/notifikasi', [NotificationSettingController::class, 'index'])->name('settings.notifikasi.index');
        Route::put('/notifikasi/update', [NotificationSettingController::class, 'update'])->name('settings.notifikasi.update');

        // Surat Pesanan classification
        Route::get('/surat-pesanan', [SuratPesananSettingController::class, 'index'])->name('settings.surat-pesanan.index');
        Route::put('/surat-pesanan', [SuratPesananSettingController::class, 'update'])->name('settings.surat-pesanan.update');

        // Purchase Order numbering per distributor
        Route::get('/purchase-order', [PurchaseOrderSettingController::class, 'index'])->name('settings.purchase-order.index');
        Route::put('/purchase-order', [PurchaseOrderSettingController::class, 'update'])->name('settings.purchase-order.update');
    });

    Route::prefix('medcare/masterData')->group(function () {
        // --- Kategori
        Route::get('/kategori/utama', [KategoriController::class, 'kategoriUtama'])->name('kategori.kategoriUtama');
        Route::get('/kategori/table', [KategoriController::class, 'table'])->name('kategori.kategoriUtama.table');
        Route::post('/kategori/store', [KategoriController::class, 'store'])->name('kategori.kategoriUtama.store');
        Route::get('/kategori/{id}/edit', [KategoriController::class, 'edit'])->name('kategori.kategoriUtama.edit');
        Route::put('/kategori/{id}/update', [KategoriController::class, 'update'])->name('kategori.kategoriUtama.update');
        Route::delete('/kategori/{id}/destroy', [KategoriController::class, 'destroy'])->name('kategori.kategoriUtama.destroy');

        // --- Margin
        Route::get('/margin', [MarginController::class, 'margin'])->name('margin.margin');
        Route::get('/margin/table', [MarginController::class, 'table'])->name('margin.table');
        Route::put('/margin/priority/update', [MarginController::class, 'updatePriority'])->name('margin.priority.update');
        Route::get('/margin/{tingkat}/getReferences', [MarginController::class, 'getReferences'])->name('margin.getReferences');
        Route::post('/margin/store', [MarginController::class, 'store'])->name('margin.store');
        Route::put('/margin/updateStatus', [MarginController::class, 'updateStatus'])->name('margin.updateStatus');
        Route::get('/margin/{id}/edit', [MarginController::class, 'edit'])->name('margin.edit');
        Route::put('/margin/{id}/update', [MarginController::class, 'update'])->name('margin.update');
        Route::delete('/margin/{id}/destroy', [MarginController::class, 'destroy'])->name('margin.destroy');

        // --- Satuan
        Route::get('/satuan', [SatuanController::class, 'satuan'])->name('satuan.satuan');
        Route::get('/satuan/table', [SatuanController::class, 'table'])->name('satuan.table');
        Route::post('/satuan/store', [SatuanController::class, 'store'])->name('satuan.store');
        Route::get('/satuan/{id}/edit', [SatuanController::class, 'edit'])->name('satuan.edit');
        Route::put('/satuan/{id}/update', [SatuanController::class, 'update'])->name('satuan.update');
        Route::put('/satuan/updateStatus', [SatuanController::class, 'updateStatus'])->name('satuan.updateStatus');
        Route::delete('/satuan/{id}/destroy', [SatuanController::class, 'destroy'])->name('satuan.destroy');
        Route::get('/satuan/exportTemplate', [SatuanController::class, 'exportTemplate'])->name('satuan.exportTemplate');
        Route::post('/satuan/import', [SatuanController::class, 'import'])->name('satuan.import');

        // --- Golongan
        Route::get('/golongan', [GolonganController::class, 'golongan'])->name('golongan.golongan');
        Route::get('/golongan/table', [GolonganController::class, 'table'])->name('golongan.table');
        Route::post('/golongan/store', [GolonganController::class, 'store'])->name('golongan.store');
        Route::get('/golongan/{id}/edit', [GolonganController::class, 'edit'])->name('golongan.edit');
        Route::put('/golongan/{id}/update', [GolonganController::class, 'update'])->name('golongan.update');
        Route::put('/golongan/updateStatus', [GolonganController::class, 'updateStatus'])->name('golongan.updateStatus');
        Route::delete('/golongan/{id}/destroy', [GolonganController::class, 'destroy'])->name('golongan.destroy');
        Route::get('/golongan/exportTemplate', [GolonganController::class, 'exportTemplate'])->name('golongan.exportTemplate');
        Route::post('/golongan/import', [GolonganController::class, 'import'])->name('golongan.import');

        // --- Main Golongan
        Route::get('/golongan/mainGolongan', [MainGolonganController::class, 'mainGolongan'])->name('golongan.mainGolongan');
        Route::get('/golongan/mainGolongan/golongan', [MainGolonganController::class, 'golongan'])->name('golongan.mainGolongan.golongan');
        Route::get('/golongan/mainGolongan/table', [MainGolonganController::class, 'table'])->name('golongan.mainGolongan.table');
        Route::post('/golongan/mainGolongan/store', [MainGolonganController::class, 'store'])->name('golongan.mainGolongan.store');
        Route::get('/golongan/mainGolongan/{id}/edit', [MainGolonganController::class, 'edit'])->name('golongan.mainGolongan.edit');
        Route::put('/golongan/mainGolongan/{id}/update', [MainGolonganController::class, 'update'])->name('golongan.mainGolongan.update');
        Route::delete('/golongan/mainGolongan/{id}/destroy', [MainGolonganController::class, 'destroy'])->name('golongan.mainGolongan.destroy');
        Route::get('/golongan/mainGolongan/exportTemplate', [MainGolonganController::class, 'exportTemplate'])->name('golongan.mainGolongan.exportTemplate');
        Route::post('/golongan/mainGolongan/import', [MainGolonganController::class, 'import'])->name('golongan.mainGolongan.import');

        // --- Sub Golongan
        Route::get('/golongan/subGolongan', [SubGolonganController::class, 'subGolongan'])->name('golongan.subGolongan');
        Route::get('/golongan/subGolongan/mainGolongan', [SubGolonganController::class, 'mainGolongan'])->name('golongan.subGolongan.mainGolongan');
        Route::get('/golongan/subGolongan/table', [SubGolonganController::class, 'table'])->name('golongan.subGolongan.table');
        Route::post('/golongan/subGolongan/store', [SubGolonganController::class, 'store'])->name('golongan.subGolongan.store');
        Route::get('/golongan/subGolongan/{id}/edit', [SubGolonganController::class, 'edit'])->name('golongan.subGolongan.edit');
        Route::put('/golongan/subGolongan/{id}/update', [SubGolonganController::class, 'update'])->name('golongan.subGolongan.update');
        Route::delete('/golongan/subGolongan/{id}/destroy', [SubGolonganController::class, 'destroy'])->name('golongan.subGolongan.destroy');
        Route::get('/golongan/subGolongan/exportTemplate', [SubGolonganController::class, 'exportTemplate'])->name('golongan.subGolongan.exportTemplate');
        Route::post('/golongan/subGolongan/import', [SubGolonganController::class, 'import'])->name('golongan.subGolongan.import');

        // -- Sediaan
        Route::get('/sediaan', [SediaanController::class, 'sediaan'])->name('sediaan.sediaan');
        Route::get('/sediaan/table', [SediaanController::class, 'table'])->name('sediaan.table');
        Route::post('/sediaan/store', [SediaanController::class, 'store'])->name('sediaan.store');
        Route::get('/sediaan/{id}/edit', [SediaanController::class, 'edit'])->name('sediaan.edit');
        Route::put('/sediaan/{id}/update', [SediaanController::class, 'update'])->name('sediaan.update');
        Route::put('/sediaan/updateStatus', [SediaanController::class, 'updateStatus'])->name('sediaan.updateStatus');
        Route::delete('/sediaan/{id}/destroy', [SediaanController::class, 'destroy'])->name('sediaan.destroy');
        Route::get('/sediaan/exportTemplate', [SediaanController::class, 'exportTemplate'])->name('sediaan.exportTemplate');
        Route::post('/sediaan/import', [SediaanController::class, 'import'])->name('sediaan.import');

        // -- Pabrikan
        Route::get('/pabrikan', [PabrikanController::class, 'pabrikan'])->name('pabrikan.pabrikan');
        Route::get('/pabrikan/table', [PabrikanController::class, 'table'])->name('pabrikan.table');
        Route::post('/pabrikan/store', [PabrikanController::class, 'store'])->name('pabrikan.store');
        Route::get('/pabrikan/{id}/edit', [PabrikanController::class, 'edit'])->name('pabrikan.edit');
        Route::put('/pabrikan/{id}/update', [PabrikanController::class, 'update'])->name('pabrikan.update');
        Route::put('/pabrikan/updateStatus', [PabrikanController::class, 'updateStatus'])->name('pabrikan.updateStatus');
        Route::delete('/pabrikan/{id}/destroy', [PabrikanController::class, 'destroy'])->name('pabrikan.destroy');
        Route::get('/pabrikan/exportTemplate', [PabrikanController::class, 'exportTemplate'])->name('pabrikan.exportTemplate');
        Route::post('/pabrikan/import', [PabrikanController::class, 'import'])->name('pabrikan.import');

        // -- Distributor
        Route::get('/distributor', [DistributorController::class, 'distributor'])->name('distributor.distributor');
        Route::get('/distributor/table', [DistributorController::class, 'table'])->name('distributor.table');
        Route::post('/distributor/store', [DistributorController::class, 'store'])->name('distributor.store');
        Route::get('/distributor/{id}/edit', [DistributorController::class, 'edit'])->name('distributor.edit');
        Route::put('/distributor/{id}/update', [DistributorController::class, 'update'])->name('distributor.update');
        Route::put('/distributor/updateStatus', [DistributorController::class, 'updateStatus'])->name('distributor.updateStatus');
        Route::delete('/distributor/{id}/destroy', [DistributorController::class, 'destroy'])->name('distributor.destroy');
        Route::get('/distributor/exportTemplate', [DistributorController::class, 'exportTemplate'])->name('distributor.exportTemplate');
        Route::post('/distributor/import', [DistributorController::class, 'import'])->name('distributor.import');

        // -- Rak
        Route::get('/rak', [RakController::class, 'rak'])->name('rak.rak');
        Route::get('/rak/table', [RakController::class, 'table'])->name('rak.table');
        Route::post('/rak/store', [RakController::class, 'store'])->name('rak.store');
        Route::get('/rak/{id}/edit', [RakController::class, 'edit'])->name('rak.edit');
        Route::put('/rak/{id}/update', [RakController::class, 'update'])->name('rak.update');
        Route::put('/rak/updateStatus', [RakController::class, 'updateStatus'])->name('rak.updateStatus');
        Route::delete('/rak/{id}/destroy', [RakController::class, 'destroy'])->name('rak.destroy');
        Route::get('/rak/exportTemplate', [RakController::class, 'exportTemplate'])->name('rak.exportTemplate');
        Route::post('/rak/import', [RakController::class, 'import'])->name('rak.import');

        // -- MasterObat
        Route::get('/masterObat', [MasterObatController::class, 'MasterObat'])->name('masterObat.MasterObat');
        Route::get('/masterObat/table', [MasterObatController::class, 'table'])->name('masterObat.table');
        Route::get('/masterObat/filter-options', [MasterObatController::class, 'filterOptions'])->name('masterObat.filterOptions');
        Route::get('/masterObat/code-prefixes', [MasterObatController::class, 'codePrefixes'])->name('masterObat.codePrefixes');
        Route::get('/masterObat/next-code', [MasterObatController::class, 'nextCode'])->name('masterObat.nextCode');
        Route::post('/masterObat/store', [MasterObatController::class, 'store'])->name('masterObat.store');
        Route::get('/masterObat/{id}/edit', [MasterObatController::class, 'edit'])->name('masterObat.edit');
        Route::put('/masterObat/{id}/update', [MasterObatController::class, 'update'])->name('masterObat.update');
        Route::put('/masterObat/updateStatus', [MasterObatController::class, 'updateStatus'])->name('masterObat.updateStatus');
        Route::delete('/masterObat/{id}/destroy', [MasterObatController::class, 'destroy'])->name('masterObat.destroy');
        Route::get('/masterObat/exportTemplate', [MasterObatController::class, 'exportTemplate'])->name('masterObat.exportTemplate');
        Route::post('/masterObat/import', [MasterObatController::class, 'import'])->name('masterObat.import');
        Route::get('/masterObat/getKategori', [MasterObatController::class, 'getKategori'])->name('masterObat.getKategori');
        Route::get('/masterObat/getSediaan', [MasterObatController::class, 'getSediaan'])->name('masterObat.getSediaan');
        Route::get('/masterObat/getGolongan', [MasterObatController::class, 'getGolongan'])->name('masterObat.getGolongan');
        Route::get('/masterObat/{id}/getMainGolongan', [MasterObatController::class, 'getMainGolongan'])->name('masterObat.getMainGolongan');
        Route::get('/masterObat/{id}/getSubGolongan', [MasterObatController::class, 'getSubGolongan'])->name('masterObat.getSubGolongan');
        Route::get('/masterObat/getSatuan', [MasterObatController::class, 'getSatuan'])->name('masterObat.getSatuan');
        Route::get('/masterObat/getPabrikan', [MasterObatController::class, 'getPabrikan'])->name('masterObat.getPabrikan');
        Route::get('/masterObat/getDistributor', [MasterObatController::class, 'getDistributor'])->name('masterObat.getDistributor');
        Route::get('/masterObat/getRak', [MasterObatController::class, 'getRak'])->name('masterObat.getRak');

        // --- Konversi Satuan Obat
        Route::get('/konversiSatuanObat', [KonversiSatuanObatController::class, 'konversi'])->name('konversiSatuanObat.konversiSatuanObat');
        Route::get('/konversiSatuanObat/table', [KonversiSatuanObatController::class, 'table'])->name('konversiSatuanObat.table');
        Route::post('/konversiSatuanObat/store', [KonversiSatuanObatController::class, 'store'])->name('konversiSatuanObat.store');
        Route::get('/konversiSatuanObat/batch/preview', [KonversiSatuanObatController::class, 'previewBatch'])->name('konversiSatuanObat.batchPreview');
        Route::post('/konversiSatuanObat/batch', [KonversiSatuanObatController::class, 'storeBatch'])->name('konversiSatuanObat.batchStore');
        Route::put('/konversiSatuanObat/{id}/sync', [KonversiSatuanObatController::class, 'sync'])->name('konversiSatuanObat.sync');
        Route::get('/konversiSatuanObat/{id}/edit', [KonversiSatuanObatController::class, 'edit'])->name('konversiSatuanObat.edit');
        Route::get('/konversiSatuanObat/getObat', [KonversiSatuanObatController::class, 'getObat'])->name('konversiSatuanObat.getObat');
        Route::get('/konversiSatuanObat/getSatuan', [KonversiSatuanObatController::class, 'getSatuan'])->name('konversiSatuanObat.getSatuan');
        Route::put('/konversiSatuanObat/{id}/update', [KonversiSatuanObatController::class, 'update'])->name('konversiSatuanObat.update');
        Route::delete('/konversiSatuanObat/{id}/destroy', [KonversiSatuanObatController::class, 'destroy'])->name('konversiSatuanObat.destroy');
        Route::get('/konversiSatuanObat/exportTemplate', [KonversiSatuanObatController::class, 'exportTemplate'])->name('konversiSatuanObat.exportTemplate');
        Route::post('/konversiSatuanObat/import', [KonversiSatuanObatController::class, 'import'])->name('konversiSatuanObat.import');

    });

    Route::prefix('medcare/menu/pembelian-dan-penerimaan')->group(function () {
        Route::get('/pembelian', [PembelianController::class, 'pembelian'])->name('pembelian.pembelian');
        Route::get('/pembelian/table', [PembelianController::class, 'table'])->name('pembelian.table');
        Route::get('/pembelian/getDistributor', [PembelianController::class, 'getDistributor'])->name('pembelian.getDistributor');
        Route::get('/pembelian/generateNoPO', [PembelianController::class, 'generateNoPO'])->name('pembelian.generateNoPO');
        Route::get('/pembelian/getObat', [PembelianController::class, 'getObat'])->name('pembelian.getObat');
        Route::get('/pembelian/riwayat-obat', [PembelianController::class, 'medicinePurchaseHistory'])->name('pembelian.medicinePurchaseHistory');
        Route::get('/pembelian/riwayat-obat/filter', [PembelianController::class, 'medicinePurchaseHistoryOptions'])->name('pembelian.medicinePurchaseHistoryOptions');
        Route::post('/pembelian/store', [PembelianController::class, 'store'])
            ->middleware(\App\Http\Middleware\EnsurePurchaseOrderSaveIsIdempotent::class)->name('pembelian.store');
        Route::get('/pembelian/{id}/edit', [PembelianController::class, 'edit'])->name('pembelian.edit');
        Route::put('/pembelian/{id}/update', [PembelianController::class, 'update'])
            ->middleware(\App\Http\Middleware\EnsurePurchaseOrderSaveIsIdempotent::class)->name('pembelian.update');
        Route::put('/pembelian/{id}/approve', [PembelianController::class, 'approve'])->name('pembelian.approve');
        Route::put('/pembelian/{id}/reject', [PembelianController::class, 'reject'])->name('pembelian.reject');
        Route::put('/pembelian/{id}/reopen-approval', [PembelianController::class, 'reopenApproval'])->name('pembelian.reopenApproval');
        Route::delete('/pembelian/{id}/destroy', [PembelianController::class, 'destroy'])->name('pembelian.destroy');
        Route::get('/pembelian/{id}/show', [PembelianController::class, 'show'])->name('pembelian.show');
        Route::get('/pembelian/{id}/surat-pesanan-narkotika', [PembelianController::class, 'suratPesananNarkotika'])->name('pembelian.suratPesananNarkotika');
        Route::get('/pembelian/{id}/surat-pesanan-psikotropika', [PembelianController::class, 'suratPesananPsikotropika'])->name('pembelian.suratPesananPsikotropika');
        Route::get('/pembelian/{id}/surat-pesanan-prekursor', [PembelianController::class, 'suratPesananPrekursor'])->name('pembelian.suratPesananPrekursor');
        Route::get('/pembelian/{id}/surat-pesanan-reguler', [PembelianController::class, 'suratPesananReguler'])->name('pembelian.suratPesananReguler');
        Route::get('/pembelian/{id}/surat-pesanan-oot', [PembelianController::class, 'suratPesananOot'])->name('pembelian.suratPesananOot');
        Route::get('/pembelian/getKonversiSatuan', [PembelianController::class, 'getKonversiSatuan'])->name('pembelian.getKonversiSatuan');
        Route::get('/pembelian/getSatuan', [PembelianController::class, 'getSatuan'])->name('pembelian.getSatuan');
        Route::post('/pembelian/konversi-satuan', [PembelianController::class, 'storeKonversiSatuan'])->name('pembelian.storeKonversiSatuan');

        Route::get('/penerimaan', [PenerimaanController::class, 'penerimaan'])->name('penerimaan.penerimaan');
        Route::get('/penerimaan/table', [PenerimaanController::class, 'table'])->name('penerimaan.table');
        Route::get('/penerimaan/obat', [PenerimaanController::class, 'receiptMedicines'])->name('penerimaan.receiptMedicines');
        Route::get('/penerimaan/generateNoPenerimaan', [PenerimaanController::class, 'generateNoPenerimaan'])->name('penerimaan.generateNoPenerimaan');
        Route::get('/penerimaan/approved-po', [PenerimaanController::class, 'approvedPurchaseOrders'])->name('penerimaan.approvedPo');
        Route::get('/penerimaan/po/{id}', [PenerimaanController::class, 'purchaseOrderDetail'])->name('penerimaan.purchaseOrderDetail');
        Route::post('/penerimaan/store', [PenerimaanController::class, 'store'])->name('penerimaan.store');
        Route::get('/penerimaan/{id}/show', [PenerimaanController::class, 'show'])->name('penerimaan.show');
        Route::get('/penerimaan/{id}/print', [PenerimaanController::class, 'printReceipt'])->name('penerimaan.print');
        Route::get('/penerimaan/{id}/edit', [PenerimaanController::class, 'edit'])->name('penerimaan.edit');
        Route::get('/penerimaan/{id}/harga-jual-preview', [PenerimaanController::class, 'hargaJualPreview'])->name('penerimaan.hargaJualPreview');
        Route::put('/penerimaan/{id}/update', [PenerimaanController::class, 'update'])->name('penerimaan.update');
        Route::put('/penerimaan/{id}/post', [PenerimaanController::class, 'post'])->name('penerimaan.post');
        Route::put('/penerimaan/{id}/cancel', [PenerimaanController::class, 'cancel'])->name('penerimaan.cancel');
        Route::delete('/penerimaan/{id}/destroy', [PenerimaanController::class, 'destroy'])->name('penerimaan.destroy');

        Route::get('/faktur', [FakturController::class, 'faktur'])->name('faktur.faktur');
        Route::get('/faktur/table', [FakturController::class, 'table'])->name('faktur.table');
        Route::get('/faktur/{id}/show', [FakturController::class, 'show'])->name('faktur.show');
        Route::put('/faktur/{id}/update', [FakturController::class, 'update'])->name('faktur.update');

        Route::get('/retur-pembelian', [ReturPembelianController::class, 'returPembelian'])->name('returPembelian.returPembelian');
        Route::get('/retur-pembelian/table', [ReturPembelianController::class, 'table'])->name('returPembelian.table');
        Route::get('/retur-pembelian/generateNoRetur', [ReturPembelianController::class, 'generateNoRetur'])->name('returPembelian.generateNoRetur');
        Route::get('/retur-pembelian/posted-receipts', [ReturPembelianController::class, 'postedReceipts'])->name('returPembelian.postedReceipts');
        Route::get('/retur-pembelian/penerimaan/{id}', [ReturPembelianController::class, 'receiptDetail'])->name('returPembelian.receiptDetail');
        Route::post('/retur-pembelian/store', [ReturPembelianController::class, 'store'])->name('returPembelian.store');
        Route::get('/retur-pembelian/{id}/show', [ReturPembelianController::class, 'show'])->name('returPembelian.show');
        Route::get('/retur-pembelian/{id}/edit', [ReturPembelianController::class, 'edit'])->name('returPembelian.edit');
        Route::put('/retur-pembelian/{id}/update', [ReturPembelianController::class, 'update'])->name('returPembelian.update');
        Route::put('/retur-pembelian/{id}/post', [ReturPembelianController::class, 'post'])->name('returPembelian.post');
        Route::put('/retur-pembelian/{id}/cancel', [ReturPembelianController::class, 'cancel'])->name('returPembelian.cancel');
        Route::put('/retur-pembelian/{id}/rencana-ganti-rugi', [ReturPembelianController::class, 'updateCompensationPlan'])->name('returPembelian.updateCompensationPlan');
        Route::post('/retur-pembelian/{id}/ganti-rugi', [ReturPembelianController::class, 'storeCompensation'])->name('returPembelian.storeCompensation');
        Route::delete('/retur-pembelian/{id}/ganti-rugi/{compensationId}', [ReturPembelianController::class, 'cancelCompensation'])->name('returPembelian.cancelCompensation');
        Route::delete('/retur-pembelian/{id}/destroy', [ReturPembelianController::class, 'destroy'])->name('returPembelian.destroy');

    });

    Route::prefix('medcare/menu/dokumen')->group(function () {
        Route::get('/', [DocumentController::class, 'index'])->name('dokumen.index');
        Route::get('/table', [DocumentController::class, 'table'])->name('dokumen.table');
        Route::get('/etiket', [LabelDocumentController::class, 'index'])->name('dokumen.etiket.index');
        Route::get('/etiket/table', [LabelDocumentController::class, 'table'])->name('dokumen.etiket.table');
        Route::get('/etiket/template/{type}', [LabelDocumentController::class, 'template'])
            ->whereIn('type', LabelDocumentController::templateTypes())
            ->name('dokumen.etiket.template');
        Route::get('/nota', [ReceiptDocumentController::class, 'index'])->name('dokumen.nota.index');
        Route::get('/nota/table', [ReceiptDocumentController::class, 'table'])->name('dokumen.nota.table');
        Route::get('/nota/template/{type}', [ReceiptDocumentController::class, 'template'])
            ->whereIn('type', ReceiptDocumentController::templateTypes())
            ->name('dokumen.nota.template');
        Route::get('/template/{type}', [DocumentController::class, 'template'])
            ->whereIn('type', DocumentArchiveService::types())
            ->name('dokumen.template');
        Route::get('/{type}/{purchaseOrder}', [DocumentController::class, 'show'])
            ->whereIn('type', DocumentArchiveService::types())
            ->whereNumber('purchaseOrder')
            ->name('dokumen.show');
    });

    Route::prefix('medcare/menu/penjualan')->group(function () {
        Route::get('/target', [SalesTargetController::class, 'index'])->name('penjualan.targets.index');
        Route::get('/target/data', [SalesTargetController::class, 'data'])->name('penjualan.targets.data');
        Route::post('/target', [SalesTargetController::class, 'store'])->name('penjualan.targets.store');
        Route::delete('/target/{target}', [SalesTargetController::class, 'destroy'])
            ->whereNumber('target')
            ->name('penjualan.targets.destroy');

        Route::get('/retur-penjualan', [ReturPenjualanController::class, 'index'])->name('returPenjualan.index');
        Route::get('/retur-penjualan/table', [ReturPenjualanController::class, 'table'])->name('returPenjualan.table');
        Route::get('/retur-penjualan/transactions', [ReturPenjualanController::class, 'transactions'])->name('returPenjualan.transactions');
        Route::get('/retur-penjualan/transactions/{id}', [ReturPenjualanController::class, 'transaction'])->name('returPenjualan.transaction');
        Route::get('/retur-penjualan/generate-number', [ReturPenjualanController::class, 'generateNumber'])->name('returPenjualan.generateNumber');
        Route::post('/retur-penjualan', [ReturPenjualanController::class, 'store'])->name('returPenjualan.store');
        Route::get('/retur-penjualan/{id}/show', [ReturPenjualanController::class, 'show'])->name('returPenjualan.show');
        Route::get('/retur-penjualan/{id}/edit', [ReturPenjualanController::class, 'edit'])->name('returPenjualan.edit');
        Route::put('/retur-penjualan/{id}', [ReturPenjualanController::class, 'update'])->name('returPenjualan.update');
        Route::put('/retur-penjualan/{id}/post', [ReturPenjualanController::class, 'post'])->name('returPenjualan.post');
        Route::put('/retur-penjualan/{id}/cancel', [ReturPenjualanController::class, 'cancel'])->name('returPenjualan.cancel');
        Route::delete('/retur-penjualan/{id}', [ReturPenjualanController::class, 'destroy'])->name('returPenjualan.destroy');

        Route::get('/pos/shift', [CashierShiftController::class, 'index'])->name('penjualan.pos.shifts');
        Route::get('/pos/shift/table', [CashierShiftController::class, 'table'])->name('penjualan.pos.shifts.table');
        Route::get('/pos/shift/status', [CashierShiftController::class, 'status'])->name('penjualan.pos.shifts.status');
        Route::post('/pos/shift/open', [CashierShiftController::class, 'open'])->name('penjualan.pos.shifts.open');
        Route::post('/pos/shift/movement', [CashierShiftController::class, 'movement'])->name('penjualan.pos.shifts.movement');
        Route::post('/pos/shift/close', [CashierShiftController::class, 'close'])->name('penjualan.pos.shifts.close');
        Route::get('/pos/shift/{shift}', [CashierShiftController::class, 'show'])
            ->whereNumber('shift')
            ->name('penjualan.pos.shifts.show');

        Route::middleware('cashier.available')->group(function () {
            Route::get('/pos', [PenjualanPosController::class, 'index'])->name('penjualan.pos');
            Route::get('/pos/patients', [PenjualanPosController::class, 'patients'])->name('penjualan.pos.patients');
            Route::get('/pos/products', [PenjualanPosController::class, 'products'])->name('penjualan.pos.products');
            Route::get('/pos/quote', [PenjualanPosController::class, 'quote'])->name('penjualan.pos.quote');
            Route::post('/pos/draft', [PenjualanPosController::class, 'storeDraft'])->name('penjualan.pos.draft');
            Route::post('/pos/complete', [PenjualanPosController::class, 'complete'])->name('penjualan.pos.complete');
        });
        Route::get('/pos/riwayat', [PenjualanPosController::class, 'history'])->name('penjualan.pos.history');
        Route::get('/pos/table', [PenjualanPosController::class, 'table'])->name('penjualan.pos.table');
        Route::get('/pos/{id}/show', [PenjualanPosController::class, 'show'])->name('penjualan.pos.show');
        Route::get('/pos/{id}/receipt', [PenjualanPosController::class, 'receipt'])->name('penjualan.pos.receipt');
        Route::get('/pos/{id}/labels', [PenjualanPosController::class, 'labels'])->name('penjualan.pos.labels');
        Route::put('/pos/{id}/cancel', [PenjualanPosController::class, 'cancel'])->name('penjualan.pos.cancel');
        Route::put('/pos/{id}/payments', [PenjualanPosController::class, 'correctPayments'])
            ->whereNumber('id')
            ->name('penjualan.pos.payments.correct');
    });

    Route::prefix('medcare/menu/keuangan')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('keuangan.index');
        Route::get('/akun-bulanan', [FinanceController::class, 'monthly'])->name('keuangan.monthly');
        Route::get('/arus-kas', [FinanceController::class, 'cashFlow'])->name('keuangan.cash-flow');
        Route::get('/buku-kas', [FinanceController::class, 'ledger'])->name('keuangan.ledger');
        Route::get('/kas-kasir', [FinanceController::class, 'cashier'])->name('keuangan.cashier');
        Route::get('/hutang-piutang', [FinanceController::class, 'obligations'])->name('keuangan.obligations');
        Route::get('/data', [FinanceController::class, 'data'])->name('keuangan.data');
        Route::get('/hutang-piutang/data', [FinanceController::class, 'obligationsData'])->name('keuangan.obligations.data');
        Route::post('/hutang-supplier/{receipt}/payments', [FinanceController::class, 'paySupplier'])
            ->whereNumber('receipt')
            ->name('keuangan.payables.pay');
        Route::post('/piutang/{sale}/payments', [FinanceController::class, 'collectReceivable'])
            ->whereNumber('sale')
            ->name('keuangan.receivables.collect');
        Route::post('/transactions', [FinanceController::class, 'store'])->name('keuangan.transactions.store');
        Route::put('/transactions/{transaction}/void', [FinanceController::class, 'void'])
            ->whereNumber('transaction')
            ->name('keuangan.transactions.void');
    });

    Route::prefix('medcare/menu/pasien')->group(function () {
        Route::get('/', [PatientController::class, 'index'])->name('pasien.index');
        Route::get('/table', [PatientController::class, 'table'])->name('pasien.table');
        Route::get('/visits', [PatientController::class, 'visits'])->name('pasien.visits');
        Route::post('/', [PatientController::class, 'store'])->name('pasien.store');
        Route::get('/{patient}', [PatientController::class, 'show'])->whereNumber('patient')->name('pasien.show');
        Route::put('/{patient}', [PatientController::class, 'update'])->whereNumber('patient')->name('pasien.update');
        Route::delete('/{patient}', [PatientController::class, 'destroy'])->whereNumber('patient')->name('pasien.destroy');
    });

    Route::prefix('medcare/menu/analisis-persediaan')->group(function () {
        Route::post('/saran-pembelian/purchase-orders', [InventoryAnalysisController::class, 'createPurchaseOrders'])
            ->name('analisisPersediaan.purchaseOrders.store');
        Route::redirect(
            '/stok-hampir-habis',
            '/medcare/menu/laporan/persediaan/stok-minimum',
        )->name('analisisPersediaan.lowStock.redirect');
        Route::get('/{analysis}/data', [InventoryAnalysisController::class, 'data'])
            ->whereIn('analysis', array_keys(\App\Services\Menu\AnalisisPersediaan\InventoryAnalysisService::TYPES))
            ->name('analisisPersediaan.data');
        Route::get('/{analysis}', [InventoryAnalysisController::class, 'index'])
            ->whereIn('analysis', array_keys(\App\Services\Menu\AnalisisPersediaan\InventoryAnalysisService::TYPES))
            ->name('analisisPersediaan.index');
    });

    Route::prefix('medcare/menu/analisis-penjualan')->group(function () {
        Route::get('/', [RevenueAnalysisController::class, 'index'])->name('analisisPenjualan.index');
        Route::get('/data', [RevenueAnalysisController::class, 'data'])->name('analisisPenjualan.data');
        Route::post('/target', [RevenueAnalysisController::class, 'storeTarget'])->name('analisisPenjualan.target.store');
        Route::get('/export/excel', [RevenueAnalysisController::class, 'excel'])->name('analisisPenjualan.export.excel');
        Route::get('/export/pdf', [RevenueAnalysisController::class, 'pdf'])->name('analisisPenjualan.export.pdf');
    });

    Route::prefix('medcare/menu/analisis-profitabilitas')->group(function () {
        Route::get('/', [ProfitabilityAnalysisController::class, 'index'])->name('analisisProfitabilitas.index');
        Route::get('/data', [ProfitabilityAnalysisController::class, 'data'])->name('analisisProfitabilitas.data');
    });

    // Alias lama dipertahankan agar bookmark dan integrasi Analisis Omzet tidak terputus.
    Route::prefix('medcare/menu/analisis-omzet')->group(function () {
        Route::get('/', [RevenueAnalysisController::class, 'index'])->name('analisisOmzet.index');
        Route::get('/data', [RevenueAnalysisController::class, 'data'])->name('analisisOmzet.data');
        Route::post('/target', [RevenueAnalysisController::class, 'storeTarget'])->name('analisisOmzet.target.store');
        Route::get('/export/excel', [RevenueAnalysisController::class, 'excel'])->name('analisisOmzet.export.excel');
        Route::get('/export/pdf', [RevenueAnalysisController::class, 'pdf'])->name('analisisOmzet.export.pdf');
    });

    Route::prefix('medcare/menu/analisis-pengadaan')->group(function () {
        Route::get('/', [ProcurementAnalysisController::class, 'index'])->name('analisisPengadaan.index');
        Route::get('/data', [ProcurementAnalysisController::class, 'data'])->name('analisisPengadaan.data');
        Route::get('/obat/{medicine}', [ProcurementAnalysisController::class, 'medicine'])
            ->whereNumber('medicine')
            ->name('analisisPengadaan.medicine');
    });

    Route::prefix('medcare/menu/laporan')->group(function () {
        Route::get('/persediaan/{report}/data', [InventoryReportController::class, 'data'])
            ->whereIn('report', array_keys(\App\Services\Menu\Laporan\InventoryReportService::TYPES))
            ->name('laporan.persediaan.data');
        Route::get('/persediaan/{report?}', [InventoryReportController::class, 'index'])
            ->whereIn('report', array_keys(\App\Services\Menu\Laporan\InventoryReportService::TYPES))
            ->name('laporan.persediaan.index');
        Route::get('/pembelian/{report}/data', [PurchaseReportController::class, 'data'])
            ->whereIn('report', array_keys(\App\Services\Menu\Laporan\PurchaseReportService::TYPES))
            ->name('laporan.pembelian.data');
        Route::get('/pembelian/{report?}', [PurchaseReportController::class, 'index'])
            ->whereIn('report', array_keys(\App\Services\Menu\Laporan\PurchaseReportService::TYPES))
            ->name('laporan.pembelian.index');
        Route::get('/penjualan/{report}/data', [SalesReportController::class, 'data'])
            ->whereIn('report', array_keys(\App\Services\Menu\Laporan\SalesReportService::TYPES))
            ->name('laporan.penjualan.data');
        Route::get('/penjualan/{report?}', [SalesReportController::class, 'index'])
            ->whereIn('report', array_keys(\App\Services\Menu\Laporan\SalesReportService::TYPES))
            ->name('laporan.penjualan.index');
    });

    Route::prefix('medcare/menu/stok')->group(function () {
        Route::middleware('stock.menus.available')->group(function () {
            Route::get('/stok', [StokController::class, 'stok'])->name('stok.stok');
            Route::get('/stok/table', [StokController::class, 'stockTable'])->name('stok.table');
            Route::get('/stok/batch/table', [StokController::class, 'batchTable'])->name('stok.batchTable');
            Route::get('/stok/riwayat-harga/table', [StokController::class, 'riwayatHargaTable'])->name('stok.riwayatHarga.table');
            Route::get('/stok/obat-options', [StokController::class, 'obatOptions'])->name('stok.obatOptions');
            Route::get('/stok/batch-options/{obatId}', [StokController::class, 'batchOptions'])->name('stok.batchOptions');
            Route::put('/stok/batch/{id}/harga-jual', [StokController::class, 'updateBatchHargaJual'])->name('stok.batch.updateHargaJual');
            Route::post('/stok/mutasi/store', [StokController::class, 'storeMutation'])->name('stok.mutasi.store');
            Route::get('/stok/diskon/reference-options', [StockDiscountRecipientController::class, 'references'])->name('stok.discount.references');
            Route::post('/stok/diskon/preview', [StockDiscountRecipientController::class, 'preview'])->name('stok.discount.preview');
            Route::put('/stok/diskon/apply', [StockDiscountRecipientController::class, 'apply'])->name('stok.discount.apply');

            Route::get('/kartu-stok', [StokController::class, 'kartuStok'])->name('kartuStok.kartuStok');
            Route::get('/kartu-stok/table', [StokController::class, 'kartuTable'])->name('kartuStok.table');
        });

        Route::get('/stock-opname', [StockOpnameController::class, 'index'])->name('stockOpname.index');
        Route::get('/stock-opname/table', [StockOpnameController::class, 'table'])->name('stockOpname.table');
        Route::post('/stock-opname', [StockOpnameController::class, 'store'])->name('stockOpname.store');
        Route::get('/stock-opname/{id}/print', [StockOpnameController::class, 'printCountSheet'])->whereNumber('id')->name('stockOpname.print');
        Route::get('/stock-opname/{id}/report.pdf', [StockOpnameController::class, 'downloadReport'])->whereNumber('id')->name('stockOpname.report');
        Route::get('/stock-opname/{id}', [StockOpnameController::class, 'show'])->name('stockOpname.show');
        Route::put('/stock-opname/{id}', [StockOpnameController::class, 'update'])->name('stockOpname.update');
        Route::delete('/stock-opname/{id}', [StockOpnameController::class, 'destroy'])->name('stockOpname.destroy');
        Route::put('/stock-opname/{id}/start', [StockOpnameController::class, 'start'])->name('stockOpname.start');
        Route::put('/stock-opname/{id}/counts', [StockOpnameController::class, 'saveCounts'])->name('stockOpname.counts');
        Route::put('/stock-opname/{id}/submit', [StockOpnameController::class, 'submit'])->name('stockOpname.submit');
        Route::put('/stock-opname/{id}/reasons', [StockOpnameController::class, 'saveReasons'])->name('stockOpname.reasons');
        Route::put('/stock-opname/{id}/verify', [StockOpnameController::class, 'verify'])->name('stockOpname.verify');
        Route::put('/stock-opname/{id}/approve', [StockOpnameController::class, 'approve'])->name('stockOpname.approve');
        Route::put('/stock-opname/{id}/reject', [StockOpnameController::class, 'reject'])->name('stockOpname.reject');
        Route::put('/stock-opname/{id}/adjust', [StockOpnameController::class, 'adjust'])->name('stockOpname.adjust');
    });
});

require __DIR__.'/auth.php';
