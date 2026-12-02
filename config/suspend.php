<?php

$userReasons = [
    'Order fiktif atau prank berulang',
    'Sering membatalkan pesanan sepihak',
    'Perilaku tidak sopan terhadap montir',
    'Gagal bayar atau bukti pembayaran palsu',
    'Aktivitas akun mencurigakan',
    'Lainnya',
];

$mitraReasons = [
    'Rating rendah berulang',
    'Ulasan buruk dari pelanggan',
    'Sering menolak atau mengabaikan pesanan',
    'Pelanggaran tarif (HET) atau perilaku',
    'Dokumen atau identitas tidak valid',
    'Tunggakan komisi atau pelanggaran operasional',
    'Lainnya',
];

return [
    'reasons_by_role' => [
        'user' => $userReasons,
        'mitra' => $mitraReasons,
    ],
    'reasons' => array_values(array_unique(array_merge($userReasons, $mitraReasons))),
];
