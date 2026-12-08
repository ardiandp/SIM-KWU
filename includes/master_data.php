<?php

declare(strict_types=1);

function masterEntities(): array
{
    return [
        'programs' => [
            'label' => 'Program', 'title' => 'Program Pelatihan',
            'permission' => 'master.manage',
            'table' => 'programs',
            'search_columns' => ['code', 'name', 'description'],
            'fields' => [
                'code' => ['label' => 'Kode', 'type' => 'text', 'required' => true, 'max' => 50],
                'name' => ['label' => 'Nama', 'type' => 'text', 'required' => true, 'max' => 150],
                'description' => ['label' => 'Deskripsi', 'type' => 'textarea'],
            ],
        ],
        'organizations' => [
            'label' => 'Organisasi', 'title' => 'Organisasi / Mitra',
            'permission' => 'master.manage', 'table' => 'organizations',
            'search_columns' => ['name', 'organization_type', 'address', 'email'],
            'fields' => [
                'name' => ['label' => 'Nama', 'type' => 'text', 'required' => true, 'max' => 150],
                'organization_type' => ['label' => 'Jenis Organisasi', 'type' => 'text', 'max' => 100],
                'address' => ['label' => 'Alamat', 'type' => 'textarea'],
                'phone' => ['label' => 'Telepon', 'type' => 'text', 'max' => 30],
                'email' => ['label' => 'Email', 'type' => 'email', 'max' => 150],
                'notes' => ['label' => 'Catatan', 'type' => 'textarea'],
            ],
        ],
        'locations' => [
            'label' => 'Lokasi', 'title' => 'Lokasi Pelatihan',
            'permission' => 'master.manage', 'table' => 'locations',
            'search_columns' => ['name', 'address', 'city', 'province'],
            'fields' => [
                'name' => ['label' => 'Nama', 'type' => 'text', 'required' => true, 'max' => 150],
                'address' => ['label' => 'Alamat', 'type' => 'textarea'],
                'city' => ['label' => 'Kota', 'type' => 'text', 'max' => 100],
                'province' => ['label' => 'Provinsi', 'type' => 'text', 'max' => 100],
                'notes' => ['label' => 'Catatan', 'type' => 'textarea'],
            ],
        ],
        'people' => [
            'label' => 'Person', 'title' => 'Person / Personel',
            'permission' => 'master.manage', 'table' => 'people',
            'search_columns' => ['full_name', 'phone', 'email'],
            'fields' => [
                'full_name' => ['label' => 'Nama Lengkap', 'type' => 'text', 'required' => true, 'max' => 150],
                'nik' => ['label' => 'NIK', 'type' => 'text', 'max' => 20],
                'npwp' => ['label' => 'NPWP', 'type' => 'text', 'max' => 25],
                'phone' => ['label' => 'Telepon', 'type' => 'text', 'max' => 30],
                'email' => ['label' => 'Email', 'type' => 'email', 'max' => 150],
                'address' => ['label' => 'Alamat', 'type' => 'textarea'],
                'notes' => ['label' => 'Catatan', 'type' => 'textarea'],
            ],
        ],
        'banks' => [
            'label' => 'Bank', 'title' => 'Master Bank',
            'permission' => 'banks.manage', 'table' => 'banks',
            'search_columns' => ['name', 'code'],
            'fields' => [
                'name' => ['label' => 'Nama Bank', 'type' => 'text', 'required' => true, 'max' => 150],
                'code' => ['label' => 'Kode Bank', 'type' => 'text', 'max' => 20],
            ],
        ],
        'rates' => [
            'label' => 'Tarif', 'title' => 'Tarif Honorarium',
            'permission' => 'rates.manage', 'table' => 'honorarium_rates',
            'search_columns' => ['role_type', 'calculation_basis', 'notes'],
            'fields' => [
                'role_type' => ['label' => 'Jenis Peran', 'type' => 'select', 'required' => true, 'options' => ['committee' => 'Panitia', 'instructor' => 'Instruktur']],
                'calculation_basis' => ['label' => 'Basis Perhitungan', 'type' => 'select', 'required' => true, 'options' => ['per_jp' => 'Per JP', 'per_day' => 'Per Hari', 'per_activity' => 'Per Kegiatan']],
                'program_id' => ['label' => 'Program', 'type' => 'program_select'],
                'jp_min' => ['label' => 'JP Minimum', 'type' => 'number'],
                'jp_max' => ['label' => 'JP Maksimum', 'type' => 'number'],
                'unit_rate' => ['label' => 'Nilai Satuan', 'type' => 'number', 'required' => true],
                'effective_from' => ['label' => 'Berlaku Mulai', 'type' => 'date', 'required' => true],
                'effective_to' => ['label' => 'Berlaku Sampai', 'type' => 'date'],
                'notes' => ['label' => 'Catatan', 'type' => 'textarea'],
            ],
        ],
    ];
}

function masterEntity(string $slug): ?array
{
    $entities = masterEntities();
    return $entities[$slug] ?? null;
}

function masterDisplayName(string $slug, array $row): string
{
    if ($slug === 'people') return (string) ($row['full_name'] ?? '');
    if ($slug === 'rates') {
        $roleLabel = ($row['role_type'] ?? '') === 'committee' ? 'Panitia' : 'Instruktur';
        $basis = (string) ($row['calculation_basis'] ?? 'per_jp');
        $rate = number_format((float) ($row['unit_rate'] ?? 0), 0, ',', '.');
        return $roleLabel . ' [' . $basis . '] - Rp ' . $rate;
    }
    return (string) ($row['name'] ?? $row['code'] ?? '');
}
