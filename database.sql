CREATE DATABASE IF NOT EXISTS inventaris_alat;
USE inventaris_alat;

CREATE TABLE IF NOT EXISTS alat (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_alat VARCHAR(150) NOT NULL,
    kategori VARCHAR(80) NOT NULL,
    kondisi ENUM('Baik','Perlu Perbaikan') NOT NULL DEFAULT 'Baik',
    stok INT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS peminjaman (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_peminjam VARCHAR(100) NOT NULL,
    kelas_bagian VARCHAR(80) NOT NULL,
    alat_id INT NOT NULL,
    jumlah INT NOT NULL,
    tanggal_pinjam DATE NOT NULL,
    tanggal_kembali DATE NOT NULL,
    status ENUM('Dipinjam','Dikembalikan') NOT NULL DEFAULT 'Dipinjam',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_alat FOREIGN KEY (alat_id) REFERENCES alat(id)
);

INSERT INTO alat (nama_alat, kategori, kondisi, stok) VALUES
('Laptop Lenovo', 'Elektronik', 'Baik', 8),
('Proyektor Epson', 'Elektronik', 'Baik', 4),
('Kabel HDMI', 'Aksesori', 'Baik', 12),
('Obeng Set', 'Perkakas', 'Baik', 6),
('Kamera DSLR', 'Multimedia', 'Perlu Perbaikan', 2);
