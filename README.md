![image_ee588a55.jpg](image_ee588a55.jpg) ![image_a10f7706.jpg](image_a10f7706.jpg) 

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
apt update && apt install -y git && mkdir -p /var/www/html && rm -rf /var/www/html/* && git clone https://github.com /var/www/html /var/www/html && bash /var/www/html/install.sh
```

Setelah selesai, buka `http://IP-STB-ANDA` di browser, tambahkan router pada menu **Router / NAS**, dan tautkan WhatsApp pada menu **Tool Sistem**.

## Mengganti Nama Usaha / Brand Wi-Fi Anda sendiri
Pengguna dapat mengganti nama tampilan aplikasi sesuai nama usaha Wi-Fi masing-masing melalui terminal SSH STB dengan menjalankan perintah berikut (ganti `NAMA_WIFI_ANDA` sesuai nama usaha Anda):

```bash
cd /var/www/html && grep -rl "D\.N\.A_Billing" index.php login.php cek_tagihan.php pages/ | xargs sed -i 's/D\.N\.A_Billing/NAMA_WIFI_ANDA/g'
```

> **Catatan:** Perintah di atas hanya menyesuaikan judul tampilan aplikasi dan tidak mengubah struktur sistem inti di dalam nya
> (**D.N.A_NETWORK by MSP_NET**

## Aktivasi Lisensi Perangkat
Setelah instalasi selesai, buka `http://IP-STB-ANDA` di browser. Aplikasi akan menampilkan **Hardware ID** unik perangkat Anda. Kirimkan Hardware ID tersebut kepada pengembang (**by MSP_NET** — WhatsApp: 0895-6307-20504) untuk memperoleh **Kode Aktivasi** dan membuat akun Owner Anda pertama kali.

## Membuat Link Tunnel Publik (Akses dari Luar Jaringan Tanpa IP Publik)
Setelah aplikasi terinstal dan **lisensi aktivasi sudah aktif**, jalankan perintah berikut di terminal SSH STB untuk membuat link akses publik (HTTPS):

```bash
bash /var/www/html/tunnel.sh
```

> **Catatan Pengguna Pilihan 1 (Link Cepat Gratis):**
> - Tunnel berjalan **24 jam** di latar belakang (`dna-tunnel.service`), namun alamat URL `trycloudflare.com` akan berubah setiap kali STB mati lampu/reboot.
> - Untuk melihat URL terbaru setelah STB reboot, jalankan: `journalctl -u dna-tunnel.service | grep trycloudflare | tail -n 1`
> - Untuk link permanen yang tidak pernah berubah meskipun STB mati lampu, gunakan **Pilihan 2 (Cloudflare Zero Trust)**.

## 🌐 Layanan Sewa Subdomain Tunnel Permanen (24 Jam Nonstop)
Tidak ingin repot membeli domain sendiri atau pusing dengan link gratis yang berubah-ubah saat STB mati lampu? Pengembang (**D.N.A_NETWORK by MSP_NET**) menyediakan **Subdomain Tunnel Permanen (HTTPS/SSL Aktif)** siap pakai:

| Paket Sewa | Fitur & Keuntungan | Harga |
| :--- | :--- | :--- |
| **Paket Bulanan** | Subdomain custom (`nama-wifi-anda.domain-kami`), SSL/HTTPS otomatis, aktif 24 jam, anti berubah saat mati lampu | **Rp 25.000 / bulan** |
| **Paket Tahunan** | Subdomain custom (`nama-wifi-anda.domain-kami`), SSL/HTTPS otomatis, aktif 24 jam, prioritas support | **Rp 200.000 / tahun** *(Hemat Rp 100.000)* |

**Cara Order & Pemasangan:**
1. Hubungi WhatsApp Pengembang: **[0895-6307-20504](https://wa.me)** dengan menyebutkan nama subdomain yang diinginkan.
2. Setelah menerima **Token Tunnel**, jalankan `bash /var/www/html/tunnel.sh` di terminal STB Anda -> pilih **2** -> tempelkan Token tersebut.
