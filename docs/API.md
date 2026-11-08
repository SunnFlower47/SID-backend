# 📊 API DOCUMENTATION - SISTEM DESA CIBATU

## 🔗 Base URL
```
Production: https://admin-dscibatu.sunnflower.site/api/v1
Development: http://localhost:8000/api/v1
```

---

## 🛡️ Proxy Gateway V2 (Warga Portal Integration)
Frontend Next.js warga berkomunikasi dengan backend Laravel melalui gateway `/api/proxy/v1/*` menggunakan protokol **CIBATU-PROXY-V2**.
- Dokumentasi lengkap spesifikasi header dan kanonisasi: [docs/proxy-signature.md](file:///d:/SISTEM-DESA-CIBATU/sistem-desa-cibatu/docs/proxy-signature.md)
- Test vectors: [docs/proxy-signature-test-vectors.json](file:///d:/SISTEM-DESA-CIBATU\sistem-desa-cibatu\docs\proxy-signature-test-vectors.json)
- Header handshake: `X-Key-Id`, `X-Timestamp`, `X-Nonce`, `X-Client-Ip`, `X-Content-Sha256`, `X-Signature`.
- Middleware proteksi: `proxy.signature.v2` (HMAC-SHA256, toleransi +-60s, anti-replay TTL 120s, fail-closed 401).

---

## 📊 Statistics API

### Get Statistics
```http
GET /api/statistics
```

**Response:**
```json
{
  "success": true,
  "data": {
    "total_penduduk": 3569,
    "total_kk": 1263,
    "total_rt": 10,
    "total_mutasi": 192,
    "total_berita": 7,
    "total_pengajuan": 45,
    "laki_laki": 1791,
    "perempuan": 1778,
    "pendidikan": {
      "SD": 1200,
      "SMP": 800,
      "SMA": 600,
      "D3": 200,
      "S1": 150
    },
    "pekerjaan": {
      "Petani": 800,
      "Wiraswasta": 600,
      "PNS": 200,
      "Buruh": 400,
      "Lainnya": 300
    }
  }
}
```

---

## 📄 Surat API

### Get Surat Types
```http
GET /api/v1/surat-types
```

**Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": "domisili",
      "name": "Surat Domisili",
      "description": "Surat keterangan domisili warga",
      "persyaratan": "- KTP\n- KK",
      "has_template": true,
      "template_code": "SKD",
      "icon": "fas fa-home",
      "color": "blue",
      "category": "Template",
      "form_json": [
        {
          "name": "alamat_domisili",
          "type": "textarea",
          "label": "Alamat Domisili Sekarang",
          "required": true,
          "placeholder": "Masukkan alamat lengkap domisili saat ini"
        }
      ]
    }
  ]
}
```

### Check NIK / Search Penduduk (Verifikasi NIK + Tanggal Lahir)
```http
POST /api/v1/search-penduduk
Content-Type: application/json

{
  "nik": "3201234567890123",
  "tanggal_lahir": "1990-01-01"
}
```

**Response:**
```json
{
  "success": true,
  "message": "Verifikasi berhasil",
  "data": {
    "id": 1,
    "nama": "Joh****************",
    "alamat": "Jl. C************, RT 0/0"
  }
}
```

### Submit Surat Pengajuan
```http
POST /api/v1/surat-pengajuan
Content-Type: multipart/form-data

penduduk_id: 1
nik: "3201234567890123"
tanggal_lahir: "1990-01-01"
surat_type: "domisili"
keperluan: "Pembuatan Rekening Bank"
tujuan: "Bank BNI"
tanggal_surat: "2024-01-15"
email_pengaju: "user@example.com"
data_tambahan: {"alamat_domisili": "Jl. Cibatu Baru No. 10"}
file_lampiran: (binary file PDF)
```

**Response:**
```json
{
  "success": true,
  "message": "Pengajuan surat berhasil dikirim",
  "nomor_resi": "REQ-240115-ABCD",
  "data": {
    "id": 1,
    "nomor_surat": null,
    "nomor_resi": "REQ-240115-ABCD",
    "jenis_surat_nama": "Surat Domisili",
    "status": "pending",
    "keperluan": "Pembuatan Rekening Bank",
    "keterangan_admin": null,
    "tanggal_pengajuan": "2024-01-15T10:30:00.000000Z",
    "created_at": "2024-01-15T10:30:00.000000Z",
    "updated_at": "2024-01-15T10:30:00.000000Z"
  }
}
```

### Check Surat Status (POST)
> **Keamanan**: Wajib menggunakan HTTP POST dengan body JSON dan token CAPTCHA. Dilindungi rate limit 5 req/menit per IP dan 10 req/jam per NIK.
```http
POST /api/v1/surat-status
Content-Type: application/json

{
  "nomor_surat": "REQ-240115-ABCD",
  "nik": "3201234567890123",
  "recaptcha_token": "token_recaptcha_v2_atau_v3"
}
```

**Response (200 OK):**
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "nomor_surat": "140/001/SKD/2024",
      "nomor_pengajuan": "REQ-240115-ABCD",
      "jenis_surat_nama": "Surat Domisili",
      "status": "selesai",
      "keperluan": "Pembuatan Rekening Bank",
      "keterangan_admin": "Silakan ambil di kantor desa",
      "tanggal_pengajuan": "2024-01-15T10:30:00.000000Z",
      "created_at": "2024-01-15T10:30:00.000000Z",
      "updated_at": "2024-01-16T09:00:00.000000Z"
    }
  ]
}
```

**Response Anti-Enumerasi (404 Not Found):**
```json
{
  "success": false,
  "message": "Data tidak ditemukan atau tidak sesuai."
}
```

### Get Surat History
```http
POST /api/v1/surat-history
Content-Type: application/json

{
  "nik": "3201234567890123",
  "tanggal_lahir": "1990-01-01"
}
```

**Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "nomor_surat": "140/001/SKD/2024",
      "nomor_resi": "REQ-240115-ABCD",
      "jenis_surat_nama": "Surat Domisili",
      "status": "selesai",
      "keperluan": "Pembuatan Rekening Bank",
      "keterangan_admin": "Silakan ambil di kantor desa",
      "tanggal_pengajuan": "2024-01-15T10:30:00.000000Z",
      "created_at": "2024-01-15T10:30:00.000000Z",
      "updated_at": "2024-01-16T09:00:00.000000Z"
    }
  ]
}
```

---

## 🏛️ Desa Info API

### Get Desa Information
```http
GET /api/desa-info
```

**Response:**
```json
{
  "success": true,
  "data": {
    "desa": {
      "nama_desa": "DESA CIBATU",
      "kecamatan": "CIBATU",
      "kabupaten": "Purwakarta",
      "provinsi": "Jawa Barat",
      "kode_pos": "41161",
      "alamat_lengkap": "Jl. Cibatu Km. 15, Desa Cibatu, Kec. Cibatu, Kab. Purwakarta, Cibatu, Purwakarta, Jawa Barat 41161",
      "telepon": "(0264) 123456",
      "email": "desacibatu.2001@gmail.com",
      "website": "https://desa-cibatu.id",
      "latitude": "-6.5001403",
      "longitude": "107.5342964"
    },
    "kepala_desa": {
      "nama": "Dr. H. John Doe, S.H., M.H.",
      "nip": "196501011990031001",
      "periode": "2020-2026"
    },
    "sekretaris": {
      "nama": "Jane Doe, S.E.",
      "nip": "197001011990032002"
    },
    "logos": {
      "desa": "/images/logo-desa.png",
      "kabupaten": "/images/logo-kabupaten.png"
    }
  }
}
```

---

## 📰 Berita API

### Get Berita List
```http
GET /api/berita?page=1&type=internal&search=judul
```

**Query Parameters:**
- `page` - Page number
- `type` - Type of news (internal, external, combined)
- `search` - Search by title
- `external_source` - External source (antara, detik, kompas, cnn)

**Response:**
```json
{
  "success": true,
  "data": {
    "current_page": 1,
    "data": [
      {
        "id": 1,
        "judul": "Pembangunan Jembatan Desa",
        "slug": "pembangunan-jembatan-desa",
        "konten": "Desa Cibatu akan membangun jembatan...",
        "gambar": "/images/berita/jembatan.jpg",
        "kategori": "Pembangunan",
        "status": "published",
        "tanggal_publish": "2024-01-15T10:00:00.000000Z",
        "penulis": "Admin Desa"
      }
    ],
    "total": 7,
    "per_page": 10
  }
}
```

### Get Combined Berita (Internal + External)
```http
GET /api/berita-combined?page=1
```

---

## 📅 Agenda API

### Get Agenda List
```http
GET /api/agenda-desa?page=1&kategori=pembangunan&tanggal=2024-01-15
```

**Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "judul": "Rapat Koordinasi Pembangunan",
      "deskripsi": "Rapat koordinasi pembangunan jembatan desa",
      "tanggal": "2024-01-20",
      "waktu": "09:00",
      "lokasi": "Balai Desa",
      "kategori": "Pembangunan",
      "status": "akan_dilaksanakan"
    }
  ]
}
```

---

## 🏗️ Transparansi API

### Get APBDes
```http
GET /api/apbdes?tahun=2024
```

### Get Proyek Pembangunan
```http
GET /api/proyek-pembangunan?status=berjalan
```

### Get Bantuan Sosial
```http
GET /api/bantuan-sosial-transparansi
```

---

## 📞 Contact API

### Submit Contact Form
```http
POST /api/v1/contact/submit
Content-Type: application/json

{
  "nama": "John Doe",
  "email": "john@example.com",
  "telepon": "081234567890",
  "subjek": "Pertanyaan Layanan",
  "pesan": "Saya ingin bertanya tentang prosedur pengajuan surat keterangan domisili. Bagaimana caranya?"
}
```

**Response:**
```json
{
  "success": true,
  "message": "Pesan berhasil dikirim! Terima kasih atas masukan Anda.",
  "data": {
    "id": 1,
    "nama": "John Doe",
    "email": "john@example.com",
    "subjek": "Pertanyaan Layanan",
    "timestamp": "07/10/2025 02:43:08"
  }
}
```

### Get Contact Information
```http
GET /api/v1/contact/info
```

**Response:**
```json
{
  "success": true,
  "data": {
    "desa": {
      "nama_desa": "DESA CIBATU",
      "kecamatan": "CIBATU",
      "kabupaten": "Purwakarta",
      "provinsi": "Jawa Barat",
      "alamat_lengkap": "Jl. Cibatu Km. 15, Desa Cibatu, Kec. Cibatu, Kab. Purwakarta, Cibatu, Purwakarta, Jawa Barat 41161",
      "telepon": "(0264) 123456",
      "email": "desacibatu.2001@gmail.com",
      "website": "https://desa-cibatu.id"
    },
    "jam_operasional": {
      "senin_jumat": "08:00 - 16:00",
      "sabtu": "08:00 - 12:00",
      "minggu": "Libur"
    },
    "kontak_penting": {
      "kepala_desa": "(0264) 123456",
      "sekretaris": "(0264) 123457",
      "puskesmas": "(0264) 123458"
    }
  }
}
```

---

## ⚠️ Error Handling

### Error Response Format
```json
{
  "success": false,
  "message": "Error message",
  "errors": {
    "field_name": ["Validation error message"]
  },
  "error_code": "VALIDATION_ERROR"
}
```

### Common Error Codes
- `VALIDATION_ERROR` - Input validation failed
- `UNAUTHORIZED` - Authentication required
- `FORBIDDEN` - Insufficient permissions
- `NOT_FOUND` - Resource not found
- `RATE_LIMITED` - Too many requests
- `SERVER_ERROR` - Internal server error

### HTTP Status Codes
- `200` - Success
- `201` - Created
- `400` - Bad Request
- `401` - Unauthorized
- `403` - Forbidden
- `404` - Not Found
- `422` - Validation Error
- `429` - Too Many Requests
- `500` - Internal Server Error

---

## 🔒 Rate Limiting

### Default Limits
- **API**: 60 requests per minute per IP
- **Login**: 5 attempts per minute per IP
- **Contact Form**: 10 submissions per minute per IP
- **Contact Submit**: 10 requests per minute per IP

### Headers
```http
X-RateLimit-Limit: 60
X-RateLimit-Remaining: 59
X-RateLimit-Reset: 1640995200
```

---

## 📝 Examples

### JavaScript/Axios Example
```javascript
import axios from 'axios';

const api = axios.create({
  baseURL: 'https://desa-cibatu.id/api',
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json'
  }
});

// Add auth token
api.interceptors.request.use(config => {
  const token = localStorage.getItem('token');
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

// Get statistics
const getStatistics = async () => {
  try {
    const response = await api.get('/statistics');
    return response.data;
  } catch (error) {
    console.error('Error:', error.response.data);
    throw error;
  }
};

// Submit surat pengajuan
const submitSuratPengajuan = async (data) => {
  try {
    const response = await api.post('/surat-pengajuan', data);
    return response.data;
  } catch (error) {
    console.error('Error:', error.response.data);
    throw error;
  }
};
```

### PHP/cURL Example
```php
<?php
$baseUrl = 'https://desa-cibatu.id/api';
$token = 'your-auth-token';

// Get statistics
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $baseUrl . '/statistics');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Accept: application/json',
    'Authorization: Bearer ' . $token
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode === 200) {
    $data = json_decode($response, true);
    echo "Total Penduduk: " . $data['data']['total_penduduk'];
} else {
    echo "Error: " . $response;
}
?>
```

---

## 📊 API Analytics

### Usage Statistics
- Total API calls per day
- Most used endpoints
- Response time metrics
- Error rate tracking

### Monitoring
- Real-time API health
- Performance metrics
- Error tracking
- Usage analytics

---

*For more information, visit [API Documentation](https://desa-cibatu.id/docs/api) or contact the development team.*
