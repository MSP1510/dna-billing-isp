# D.N.A_Billing ISP Management System

Aplikasi manajemen billing RT/RW Net & ISP berbasis web (PHP, MariaDB, Nginx, MikroTik RouterOS API, dan WhatsApp Gateway Baileys).

## Fitur Utama
- **Sinkronisasi MikroTik Winbox**: Manajemen profil PPPoE/Hotspot & auto-sync *Rate Limit* bandwidth.
- **Auto-Isolir & Aktivasi Real-Time**: Memindahkan profil PPP ke `ISOLIR` & memutus koneksi aktif otomatis saat jatuh tempo terlewati, serta mengaktifkan kembali secara otomatis saat tagihan lunas.
- **WhatsApp Gateway Terintegrasi**: Pengingat tagihan otomatis (**H-3**, **H-1**, dan **Hari-H** jatuh tempo), notifikasi isolir + QRIS, serta pengiriman PDF invoice lunas. Mendukung penautan via **QR Code** maupun **Kode Pairing 8-Digit Nomor HP**.
- **Perpanjangan Siklus Otomatis**: Tanggal jatuh tempo otomatis maju `+1 bulan` setiap kali pembayaran dilunasi.

## Instalasi Otomatis di STB Armbian (Ubuntu / Debian)
Jalankan perintah berikut sebagai `root` di terminal SSH STB baru:

```bash
rm -rf /var/www/html/* && git clone https://github.com /var/www/html /var/www/html && bash /var/www/html/install.sh
```

Setelah selesai, buka `http://IP-STB-ANDA` di browser, tambahkan router pada menu **Router / NAS**, dan tautkan WhatsApp pada menu **Tool Sistem**.
