<div align="center">

# TUT.EDU — Tech Up Training & Education

**Learn. Build. Share.**

Platform ekosistem edukasi teknologi informasi (IT) berbasis web yang menyatukan pembelajaran interaktif, ruang kreasi kelas (*Creator Studio*), asisten belajar AI (**TUT AI**), serta portofolio kompetensi publik dalam satu arsitektur terpadu.

[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![Livewire](https://img.shields.io/badge/Livewire-SFC-FB70A9?style=for-the-badge&logo=livewire&logoColor=white)](https://livewire.laravel.com)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-v4.0-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![MySQL](https://img.shields.io/badge/MySQL-Database-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-1E45FB?style=for-the-badge)](LICENSE)

</div>

---

## Tentang Proyek

**TUT.EDU** dirancang untuk mengatasi fragmentasi dalam proses belajar teknologi digital — di mana pembelajar biasanya harus memisahkan tempat belajar materi, tempat berbagi ilmu, dan tempat memajang portofolio pencapaian.

Platform ini membangun siklus tertutup yang saling terhubung dengan dua role akun utama (`user` dan `admin`):

1. **LEARN** — Menjelajahi katalog kelas resmi (*Official*) maupun komunitas, mempelajari materi multi-aset, mengerjakan kuis interaktif, dan berdiskusi dengan **TUT AI**.
2. **BUILD** — Merancang kelas sendiri melalui *Creator Studio* lengkap dengan silabus, chapter, lesson, kuis evaluasi, serta pengajuan review ke Admin.
3. **SHARE** — Menampilkan progres belajar, kelas buatan, koleksi sertifikat digital, dan tautan portofolio eksternal melalui halaman profil publik (`/profile/{username}`).

---

## Fitur Utama

### 1. Learn — Pengalaman Belajar
* **Universal Course Catalog:** Pencarian *real-time* dan filter multi-parameter (Kategori, Tingkat Kesulitan, Sumber Kelas Official/Community, dan Rating).
* **Course Detail & Syllabus Preview:** Tinjauan kurikulum lengkap, informasi kreator, jumlah peserta, rating rata-rata, dan pendaftaran sekali klik (*One-Click Enrollment*).
* **Personalized My Learning Dashboard:** Pemantauan statistik progres keseluruhan serta pemisahan kelas *In Progress* dan *Completed*.
* **Multi-Asset Lesson Viewer:** Mendukung artikel teks teknis, embed video YouTube, gambar/infografis, serta blok kode dengan tombol salin cepat.
* **Granular Progress Tracking:** Validasi penyelesaian per lesson dengan kalkulasi persentase otomatis.
* **Interactive Quiz Engine:** Pengerjaan soal dengan penyimpanan jawaban otomatis, penilaian instan (*automatic grading*), riwayat percobaan, dan halaman *review* jawaban benar/salah.
* **Course Rating & Discussion:** Penilaian 1–5 bintang (terbuka saat progres mencapai 100%) dan forum komentar diskusi khusus peserta terdaftar.
* **TUT AI — IT Learning Assistant:** Asisten belajar IT terintegrasi API AI untuk penjelasan konsep pemrograman, analisis pesan error, dan saran debugging lengkap dengan riwayat percakapan per akun dan *prompt template* cepat.

### 2. Build — Creator Studio
* **Class Creation & Draft Management:** Pembuatan dan pengeditan informasi dasar kelas komunitas yang tersimpan otomatis sebagai draf.
* **Curriculum Builder:** Pengelolaan CRUD Chapter & Lesson, pengurutan posisi (*move up/down*), unggah gambar materi, serta pratinjau langsung (*Lesson Preview*).
* **Quiz Designer:** Pembuatan kuis evaluasi, *passing score*, manajemen pertanyaan, pilihan jawaban (2–6 opsi), penandaan kunci jawaban benar, dan pengurutan soal.
* **Readiness Validation & Submission Engine:** Pemeriksaan otomatis kelengkapan syarat sebelum pengajuan review ke Admin, dilengkapi *Revision & Feedback Inbox* untuk menindaklanjuti catatan revisi.

### 3. Share — Portofolio Publik & Profil
* **Public Profile (`/profile/{username}`):** Etalase portofolio publik yang dapat diakses tamu maupun rekruter.
* **Learning Milestones & Privacy Controls:** Ringkasan statistik belajar dan daftar kelas diikuti dengan pengaturan privasi (*toggle* tampilkan/sembunyikan).
* **Created Classes Showcase:** Menampilkan seluruh kelas terpublikasi buatan pengguna.
* **Digital Certificate Repository:** Unggah, edit, hapus, dan tampilan galeri dokumen sertifikat (PDF/JPG/PNG/WEBP) dengan validasi keamanan MIME.
* **External Portfolio & Account Settings:** Tautan GitHub, LinkedIn, dan Personal Website, serta manajemen nama, avatar, bio, email, dan password.

### 4. Admin Governance
* **Executive Dashboard & Analytics:** Ringkasan KPI platform, perbandingan Official vs Community, grafik pertumbuhan interaktif (**Chart.js**) dengan filter periode (`7d`, `30d`, `6m`, `12m`, `all`), serta ekspor laporan ke **Excel (`.xlsx`)** dan **PDF**.
* **Curated Class Review Desk:** Inspeksi kelengkapan kurikulum & kuis, *Approve & Publish* dalam satu transaksi, *Structured Rejection* dengan poin-poin perbaikan dinamis, dan riwayat review.
* **Official Class Studio:** Pembuatan, pengelolaan, dan publikasi langsung kelas resmi TUT.EDU tanpa antrean review komunitas.
* **Central Course Management:** Monitoring seluruh kelas serta fitur pengarsipan (*Archive*) dan pemulihan publikasi (*Restore*).
* **User Life-cycle Governance:** Pencarian, filter role/status, detail aktivitas pengguna, serta pemblokiran (*Block*) dan aktivasi ulang akun.
* **Taxonomy & Content Moderation:** Manajemen kategori kelas (CRUD + proteksi relasi) serta moderasi komentar diskusi komunitas (*Hide/Restore*).

---

## Tech Stack

| Kategori | Teknologi |
| :--- | :--- |
| **Backend Framework** | Laravel 13 (PHP 8.3+) |
| **Full-Stack Interactivity** | Livewire 4 (Single-File Components) & Alpine.js |
| **Styling & Build Tool** | Tailwind CSS v4 (`@tailwindcss/vite`) & Vite 8 |
| **Database** | SQLite (default lokal/testing) / MySQL |
| **Data Visualization** | Chart.js |
| **Reporting & Export** | Maatwebsite Excel & Barryvdh DomPDF |
| **AI Integration** | Google Gemini API (`GeminiChatService`) |
| **Typography** | Instrument Sans & JetBrains Mono (Bunny Fonts) |

---

## Identitas Visual (*Modern Clean Tech*)

| Token | Kode Warna | Penggunaan |
| :--- | :--- | :--- |
| **Primary Brand** | `#1E45FB` | Tombol utama, aksen navigasi aktif, hero surface |
| **Accent Lime** | `#CDF22B` | Badge *Official*, highlight kunci, CTA sekunder |
| **Background Canvas** | `#FDFBF7` | Latar belakang utama halaman |
| **Surface** | `#FFFFFF` | Permukaan kartu, tabel, dan formulir |
| **Ink / Text** | `#171717` | Teks utama dan heading |

---

## Instalasi Lokal

### Prasyarat
* PHP >= 8.3 & Composer
* Node.js >= 20 & NPM
* SQLite (default di `.env.example`) atau MySQL Server (Laravel Herd, FlyEnv, Laragon, atau XAMPP)

### Langkah Instalasi

1. **Clone repositori**
   ```bash
   git clone [https://github.com/Ekuivalen07/NAMA-REPO-KAMU.git](https://github.com/Ekuivalen07/NAMA-REPO-KAMU.git)
   cd NAMA-REPO-KAMU
   ```

2. **Install dependensi PHP & JavaScript**
   ```bash
   composer install
   npm install
   ```

3. **Konfigurasi file `.env`**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Sesuaikan konfigurasi database dan API key AI pada file `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=tut_edu
   DB_USERNAME=root
   DB_PASSWORD=

   # Konfigurasi API TUT AI (sesuaikan dengan variabel di config/services.php)
   GEMINI_API_KEY=your_gemini_api_key_here
   GEMINI_MODEL=gemini-3.8-flash
   GEMINI_FALLBACK_MODELS=gemini-3.6-flash,gemini-3.5-flash-lite
   GEMINI_TIMEOUT=55
   GEMINI_MAX_RETRIES=1
   GEMINI_RETRY_DELAY_MS=400
   ```

4. **Jalankan migrasi database & storage link**
   ```bash
   php artisan migrate --seed
   php artisan storage:link
   ```
   > **Catatan:** Jalankan `php artisan migrate` tanpa `--seed` apabila kamu tidak menggunakan database seeder.

5. **Jalankan aplikasi**
   ```bash
   # Terminal 1 — Build / dev server Tailwind CSS & Vite
   npm run dev

   # Terminal 2 — Server lokal Laravel (lewati jika menggunakan Laravel Herd)
   php artisan serve
   ```

Aplikasi dapat diakses di `http://127.0.0.1:8000` (atau `http://tut_edu.test` jika menggunakan Laravel Herd).

---

## Tangkapan Layar

> Simpan hasil screenshot aplikasi di folder `docs/screenshots/` lalu aktifkan tautan di bawah ini:

| Halaman | Preview |
| :--- | :--- |
| **Landing Page** | `docs/screenshots/landing.png` |
| **User Dashboard** | `docs/screenshots/dashboard.png` |
| **Explore Classes** | `docs/screenshots/explore.png` |
| **Ruang Belajar & TUT AI** | `docs/screenshots/learning.png` |
| **Admin Executive Dashboard** | `docs/screenshots/admin-dashboard.png` |

---

## Author

**Ekuivalen Muhammad Firdaus**
* Mahasiswa Teknologi Rekayasa Perangkat Lunak (TRPL) — Politeknik IDN Bogor
* GitHub: [@Ekuivalen07](https://github.com/Ekuivalen07)
* Portfolio: [portfolio.ekuivalen.my.id](https://portfolio.ekuivalen.my.id)

---

## Lisensi

Proyek ini dilisensikan di bawah [MIT License](LICENSE).
