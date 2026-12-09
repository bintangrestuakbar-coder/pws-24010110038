# Webservice REST API Wilayah (Province, City, District)

## Identitas Mahasiswa

- **Nama**: `[Bintang restu akbar]`
- **NIM**: `24010110038`

## Perhitungan Nomor Provinsi

Rumus:

```text
Nomor provinsi = (dua digit terakhir NIM mod 38) + 1
```

Perhitungan untuk NIM `24010110038`:

```text
Dua digit terakhir NIM = 38
Nomor provinsi = (38 mod 38) + 1 = 0 + 1 = 1
```

Berdasarkan tabel provinsi pada modul, nomor **1** adalah **Aceh** (Kode Kemendagri: **11**).

### Data Seeder Wilayah (Aceh)

- **Province (`ProvinceSeeder`)**: `ACEH` - Aceh (beserta `NTB` dan `NTT` dari praktikum)
- **City (`CitySeeder`)**:
  - `11.01` - Kabupaten Aceh Selatan
  - `11.06` - Kabupaten Aceh Besar
  - `11.71` - Kota Banda Aceh
  - `11.72` - Kota Sabang
- **District (`DistrictSeeder`)**:
  - `11.01.01` - Bakongan (Kabupaten Aceh Selatan)
  - `11.01.02` - Kluet Utara (Kabupaten Aceh Selatan)
  - `11.06.01` - Lhoong (Kabupaten Aceh Besar)
  - `11.06.02` - Lhoknga (Kabupaten Aceh Besar)
  - `11.71.01` - Baiturrahman (Kota Banda Aceh)
  - `11.71.02` - Kuta Alam (Kota Banda Aceh)
  - `11.72.01` - Sukakarya (Kota Sabang)
  - `11.72.02` - Sukajaya (Kota Sabang)

## Daftar Endpoint API

Semua endpoint berada di bawah prefix `/api` dan menggunakan header `Accept: application/json`.

### City

| Method | Endpoint | Keterangan | Status |
| --- | --- | --- | --- |
| GET | `/api/cities` | Daftar kota (paginasi 10 per halaman, urut `code`) | `200` |
| GET | `/api/provinces/{province}/cities` | Daftar kota dalam satu provinsi (paginasi 10, urut `code`) | `200` / `404` |
| GET | `/api/cities/{city}` | Detail kota beserta data induk (`province`) | `200` / `404` |
| POST | `/api/cities` | Tambah kota baru | `201` / `422` |
| PUT / PATCH | `/api/cities/{city}` | Ubah data kota (`PUT` wajib lengkap, `PATCH` sebagian) | `200` / `422` |
| DELETE | `/api/cities/{city}` | Hapus kota (soft delete; ditolak `409` jika masih punya kecamatan) | `204` / `409` |

### District

| Method | Endpoint | Keterangan | Status |
| --- | --- | --- | --- |
| GET | `/api/districts` | Daftar kecamatan (paginasi 10 per halaman, urut `code`) | `200` |
| GET | `/api/cities/{city}/districts` | Daftar kecamatan dalam satu kota (paginasi 10, urut `code`) | `200` / `404` |
| GET | `/api/districts/{district}` | Detail kecamatan beserta data induk (`city`) | `200` / `404` |
| POST | `/api/districts` | Tambah kecamatan baru | `201` / `422` |
| PUT / PATCH | `/api/districts/{district}` | Ubah data kecamatan (`PUT` wajib lengkap, `PATCH` sebagian) | `200` / `422` |
| DELETE | `/api/districts/{district}` | Hapus kecamatan (soft delete) | `204` |

### Penanganan Error Tambahan

- `DELETE /api/provinces/{province}` mengembalikan `409` (`{"message": "Province still has cities."}`) jika provinsi masih memiliki kota.
- `DELETE /api/cities/{city}` mengembalikan `409` (`{"message": "City still has districts."}`) jika kota masih memiliki kecamatan.
- ID yang tidak ditemukan mengembalikan `404` (`{"message": "Data not found"}`).
- URL yang tidak ditemukan mengembalikan `404` (`{"message": "Endpoint not found"}`).
