# D'Herbs

Kedai [dherbs.shop](https://dherbs.shop) menggunakan React dan API PHP.

```bash
npm ci
npm run lint
npm run build
```

`kod` ialah branch sumber. GitHub Actions membina `dist` dan menerbitkannya ke
`main` untuk Hostinger. Guna branch lain untuk semakan sebelum menggabungkan
perubahan ke `kod`.

## Akaun Rumah pertama

Tetapkan kod rawak sekurang-kurangnya 32 aksara melalui `DHERBS_SETUP_KEY`
atau fail peribadi `dherbs-data/house-setup.key` di direktori induk
`public_html`. Gunakan laluan di luar direktori awam dan hadkan akses fail
kepada pemilik. Kod ini berasingan daripada kata laluan akaun.

Dengan kod tersedia, halaman `/masuk` memaparkan borang penyediaan Rumah.
Isi butiran pentadbir dan kod tersebut, kemudian pilih **Buka meja rumah**.
Selepas akaun berjaya dibuka, buang fail kod atau pemboleh ubah tersebut.

## Pesanan dropship

Dropship menghantar butiran pelanggan melalui troli. Rumah membuka
**Pesanan**, menyemak bayaran yang diterima dan menekan **Sahkan bayaran**.
Selepas bungkusan diserahkan kepada kurier, Rumah menekan **Sudah dihantar**.
Bayaran dan pengesanan kurier dikendalikan secara manual.
