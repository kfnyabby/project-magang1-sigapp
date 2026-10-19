/**
 * Modul Utilitas WhatsApp untuk SIGAPP.
 *
 * PRIVASI:
 * Sesuai aturan PRD dan privasi rekam medis:
 * Pesan WhatsApp HANYA boleh memuat nama PIC dan nama pengirim.
 * TIDAK BOLEH memuat data pasien (nama_pasien, no_rm, no_sep, id_kunjungan).
 */

/**
 * Membangun URL tautan WhatsApp (wa.me) dengan nomor dan pesan ter-encode.
 *
 * @param nomor Nomor WhatsApp tujuan (format 628xxxxxxxxxx)
 * @param pesan Isi pesan yang akan dikirim
 * @returns URL lengkap wa.me
 */
export function buildWhatsAppUrl(nomor: string, pesan: string): string {
  const cleanNomor = nomor.replace(/\D/g, '');
  return `https://wa.me/${cleanNomor}?text=${encodeURIComponent(pesan)}`;
}

/**
 * Membangun pesan standar untuk konfirmasi/tindak lanjut PIC.
 *
 * PERHATIAN PRIVASI:
 * Fungsi ini HANYA menerima namaPic dan namaPengirim.
 * Dilarang menyertakan field rekam medis pasien apapun.
 *
 * @param namaPic Nama PIC tujuan
 * @param namaPengirim Nama user/pengirim yang sedang login
 * @returns Kalimat pesan WhatsApp standar
 */
export function buildPicMessage(namaPic: string, namaPengirim: string): string {
  return `Halo ${namaPic}, saya ${namaPengirim} dari SIGAPP. Mohon dibantu tindak lanjut kasus potensi pending yang tercatat atas nama Anda.`;
}
