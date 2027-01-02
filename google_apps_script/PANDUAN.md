# Integrasi Google Sheets (Apps Script) - Pinjam TI PT KAI Divre III

1. Buat Google Sheets baru di Google Drive (terpisah dari web).
2. Buka menu **Extensions > Apps Script**.
3. Hapus kode bawaan, lalu tempel seluruh isi file `Code.gs`.
4. Klik **Save**, pilih fungsi `setupTemplate` di toolbar atas, lalu klik **Run** (izinkan akses saat diminta) untuk membuat template PT KAI Divre III Palembang otomatis.
5. Klik **Deploy > New deployment**.
   - Type: **Web app**
   - Execute as: **Me**
   - Who has access: **Anyone**
6. Salin URL Web App (`https://script.google.com/macros/s/.../exec`).
7. Buka `config/db.local.php` di server (XAMPP atau InfinityFree `/htdocs/config/db.local.php`), lalu tambahkan:

```php
'gsheet_webhook' => 'https://script.google.com/macros/s/ISI_ID_ANDA/exec',
```

Selesai. Setiap kali ada peminjaman baru, persetujuan, penolakan, pengembalian, atau pembatalan di web, baris pada Google Sheets akan otomatis tersinkron secara langsung.
