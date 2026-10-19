# ==============================================================================
# Script Pengujian Otomatis MOGOKIN Backend di atas PostgreSQL 18.6
# ==============================================================================

Write-Host ">>> Memeriksa koneksi ke PostgreSQL 18 & database mogokin_test..." -ForegroundColor Cyan

# Pastikan database testing 'mogokin_test' tersedia
php artisan tinker --execute="try { DB::statement('CREATE DATABASE mogokin_test'); } catch (\Exception \$e) {}" *>$null

Write-Host ">>> Membersihkan cache konfigurasi Laravel..." -ForegroundColor Cyan
php artisan config:clear --ansi

Write-Host ">>> Menjalankan seluruh test suite menggunakan phpunit.pgsql.xml..." -ForegroundColor Green
Write-Host "----------------------------------------------------------------------"

# Jalankan pengujian langsung dengan phpunit.pgsql.xml
.\vendor\bin\phpunit -c phpunit.pgsql.xml --testdox

Write-Host "----------------------------------------------------------------------"
Write-Host ">>> Pengujian di PostgreSQL 18.6 Selesai." -ForegroundColor Green
