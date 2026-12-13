<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Lang file.
 *
 * @package    koperedashboard_userimport
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$string['back_mapping'] = 'Kembali ke pemetaan';
$string['cannotreadcsv'] = 'Tidak dapat membaca file CSV.';
$string['cap_manage'] = 'Kelola impor pengguna';
$string['cap_manage_desc'] = 'Unggah file CSV, pratinjau baris, dan jalankan impor pengguna di dalam Kopere Dashboard.';
$string['confirm_import'] = 'Impor pengguna sekarang';
$string['course_not_found'] = 'Kursus tidak ditemukan.';
$string['customfields'] = 'Bidang profil khusus';
$string['filename'] = 'File';
$string['group_not_found'] = 'Grup tidak ditemukan di kursus yang dipilih.';
$string['idnumbercourse'] = 'Nomor ID kursus';
$string['invalidcsv'] = 'File ini tampaknya bukan CSV valid dengan header.';
$string['invalidemail'] = 'Alamat email tidak valid.';
$string['invalidfiletype'] = 'Hanya file .csv atau .txt yang diterima.';
$string['invalidtoken'] = 'Token impor tidak valid atau sudah kedaluwarsa.';
$string['invalidusername'] = 'Nilai nama pengguna tidak valid.';
$string['manage_intro'] = 'Unggah file CSV untuk membuat pengguna, menggunakan kembali akun yang sudah ada, mengisi bidang profil khusus, dan secara opsional mendaftarkan mereka ke kursus dan grup.';
$string['manualinstance_missing'] = 'Kursus {$a} tidak memiliki instance pendaftaran manual yang aktif.';
$string['manualplugin_missing'] = 'Plugin pendaftaran manual tidak tersedia di situs Moodle ini.';
$string['mappingerror_email'] = 'Petakan kolom email.';
$string['mappingerror_firstname'] = 'Petakan kolom nama depan (atau kolom nama lengkap).';
$string['menu_desc'] = 'Impor pengguna melalui CSV, pratinjau hasilnya, buat akun, dan secara opsional daftarkan mereka ke kursus/grup.';
$string['menu_title'] = 'Impor pengguna';
$string['missingemail'] = 'Email belum diisi.';
$string['missingfirstname'] = 'Nama depan belum diisi.';
$string['missingtempfile'] = 'File CSV sementara sudah tidak ada.';
$string['missingusername'] = 'Nama pengguna belum diisi.';
$string['pluginname'] = 'Impor pengguna';
$string['preview_intro'] = 'Tinjau baris pertama, petakan setiap kolom CSV, dan jalankan pratinjau sebelum mengimpor.';
$string['preview_title'] = 'Pratinjau dan pemetaan';
$string['result_alreadyenrolled'] = 'Sudah terdaftar';
$string['result_courseenrolled'] = 'Terdaftar di {$a}';
$string['result_groupadded'] = 'Ditambahkan ke grup {$a}';
$string['result_usercreated'] = 'Pengguna dibuat';
$string['result_userexists'] = 'Pengguna sudah ada';
$string['run_preview'] = 'Jalankan pratinjau';
$string['saveuploaderror'] = 'Tidak dapat menyimpan file yang diunggah ke penyimpanan sementara Moodle.';
$string['select_column'] = 'Pilih kolom';
$string['separator'] = 'Pemisah terdeteksi';
$string['separator_comma'] = 'Koma (,)';
$string['separator_semicolon'] = 'Titik koma (;)';
$string['separator_tab'] = 'Tab';
$string['shortnamecourse'] = 'Nama singkat/nama lengkap kursus';
$string['start_over'] = 'Mulai impor baru';
$string['status_created'] = 'Dibuat';
$string['status_error'] = 'Kesalahan';
$string['status_existing'] = 'Pengguna yang sudah ada';
$string['status_ok'] = 'Siap';
$string['status_willcreate'] = 'Akan dibuat';
$string['summary_create'] = 'Akan dibuat';
$string['summary_created'] = 'Pengguna dibuat';
$string['summary_enrolled'] = 'Pendaftaran baru';
$string['summary_errors'] = 'Kesalahan';
$string['summary_existing'] = 'Sudah ada';
$string['summary_total'] = 'Baris';
$string['summary_withcourse'] = 'Baris dengan kursus';
$string['table_course'] = 'Kursus';
$string['table_email'] = 'Email';
$string['table_firstname'] = 'Nama depan';
$string['table_group'] = 'Grup';
$string['table_lastname'] = 'Nama belakang';
$string['table_line'] = 'Baris';
$string['table_message'] = 'Pesan';
$string['table_status'] = 'Status';
$string['table_username'] = 'Nama pengguna';
$string['tip_detectseparator'] = 'Plugin mendeteksi otomatis file yang dipisahkan titik koma, koma, dan tab.';
$string['tip_existing'] = 'Pengguna yang sudah ada tidak diduplikasi. Mereka tetap dapat menerima data bidang khusus dan pendaftaran kursus.';
$string['tip_headers'] = 'Baris CSV pertama diperlakukan sebagai baris header.';
$string['tip_password'] = 'Jika pengguna baru tidak memiliki kata sandi atau kata sandinya sangat pendek, kata sandi acak akan dibuat dan perubahan kata sandi wajib akan diaktifkan.';
$string['upload_csv'] = 'Unggah file CSV';
$string['upload_submit'] = 'Lanjutkan';
$string['uploaderror'] = 'Kirim file CSV yang valid.';
