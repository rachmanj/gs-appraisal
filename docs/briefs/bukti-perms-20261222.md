# Brief — unggah bukti gagal setelah deploy: direktori `storage/app/evidence` tidak bisa ditulis www-data

Iwan: "fungsionalitas copas bukti dan unggah file masih belum berhasil disimpan. perbaiki #gsappraisal".

## Penyebab (SUDAH DIUKUR Lead di produksi)
`POST /kpi/173/bulan/1/bukti` mengembalikan **500**. Log produksi (`storage/logs/laravel.log`):

```
production.ERROR: Unable to create a directory at /var/www/html/storage/app/evidence/2026/173/1. mkdir(): Permission denied
  (League\Flysystem\UnableToCreateDirectory)
```

`docker-compose.yml` men-bind-mount `./evidence:/var/www/html/storage/app/evidence`. Direktori host `/home/rachmanj/docker-apps/gs-app/evidence` dimiliki `rachmanj:rachmanj` (uid 1000, mode `775`), sedangkan PHP-apache menulis sebagai **www-data (uid 33)** → tidak boleh `mkdir`. Lead sudah memperbaiki produksi segera dengan `docker exec -u root gs-app chown -R www-data:www-data /var/www/html/storage/app/evidence`, dan sesudah itu `POST …/bukti` = **302** dan bukti muncul di daftar (bukti uji sudah dihapus lagi, tab kembali `Bukti (0)`).

Masalahnya: tiap deploy ulang (rsync + recreate container) bisa mengembalikan kondisi tidak bisa ditulis — perbaikan harus **permanen di skrip deploy**.

## Perubahan yang diminta (`deploy/deploy_gs_vps_iwan2.sh`)
1. Setelah `docker compose up -d` (blok "build & up"), tambahkan langkah perbaikan izin, misal blok baru "-- izin storage --":
   ```bash
   docker exec -u root gs-app chown -R www-data:www-data \
     /var/www/html/storage/app/evidence /var/www/html/storage/logs \
     /var/www/html/storage/framework /var/www/html/bootstrap/cache
   docker exec -u root gs-app chmod -R u+rwX,g+rwX /var/www/html/storage /var/www/html/bootstrap/cache
   ```
   Jalankan idempoten (aman bila diulang), jangan gagalkan deploy bila `chown` gagal karena direktori belum ada (`|| true` hanya bila memang perlu, dan tetap cetak peringatan).
2. Di `verify()`, tambahkan pemeriksaan tulis nyata sebagai www-data dan cetak hasilnya, contoh:
   ```bash
   docker exec -u www-data gs-app sh -c 'd=/var/www/html/storage/app/evidence; mkdir -p $d/.probe && touch $d/.probe/x && rm -rf $d/.probe && echo "  evidence writable: ya"' \
     || echo "  evidence writable: TIDAK"
   ```
3. Jangan mengubah port, nama container, langkah migrasi/impor, atau bagian lain skrip.
4. (Opsional, kalau mudah) tambahkan catatan singkat di `deploy/README.md` bahwa direktori `evidence` di host harus bisa ditulis uid 33 dan skrip deploy sudah mengurusnya.

## Verifikasi wajib (laporkan)
- `bash -n deploy/deploy_gs_vps_iwan2.sh` → bersih.
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: 95 passed / 605 assertions) — tidak boleh ada yang turun.
- **JANGAN menjalankan deploy atau menyentuh server produksi.** Cukup laporkan isi blok baru yang ditambahkan.

## Larangan
JANGAN membaca `.env`; jangan menyentuh server produksi (ssh/docker remote) atau mengubah data; jangan commit, push, deploy; jangan menambah dependensi.
