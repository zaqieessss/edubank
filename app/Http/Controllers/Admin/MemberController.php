<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GradeLevel;
use App\Enums\Major;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\MemberService;
use Exception;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Class MemberController (Admin)
 * 
 * Controller ini mengelola data master Siswa / Anggota Sekolah (Member SMKN 1 Bantul):
 * 1. Menampilkan daftar siswa dengan filter multi-kriteria (jurusan, tingkat kelas, status registrasi, kata kunci).
 * 2. Menambah, mengedit, dan memperbarui data siswa secara manual (CRUD).
 * 3. Menghapus data siswa dengan proteksi integritas perbankan (siswa berrekening tidak dihapus, melainkan dinonaktifkan).
 * 4. Mengunduh template import siswa resmi berformat CSV atau Excel (.xlsx).
 * 5. Mengunggah dan mengimpor data siswa massal dari file Excel/CSV menggunakan MemberService.
 * 6. Pencarian siswa aktif (autocomplete) untuk pemilihan pengecualian kenaikan kelas.
 * 7. Memproses kenaikan kelas massal (Mass Grade Promotion) seluruh siswa sekolah.
 */
class MemberController extends Controller
{
    /**
     * Injeksi MemberService untuk menangani logika manipulasi data siswa tingkat lanjut.
     */
    public function __construct(
        protected MemberService $memberService
    ) {}

    /**
     * Menampilkan halaman indeks daftar siswa lengkap dengan filter pencarian.
     * 
     * @param Request $request
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $query = Member::query();

        // Filter berdasarkan Program Keahlian / Jurusan (RPL, AKL, TKJ, dll.)
        if ($request->filled('major')) {
            $query->where('major', $request->major);
        }

        // Filter berdasarkan Tingkat Kelas (10, 11, 12, atau alumni)
        if ($request->filled('grade_level')) {
            $query->where('grade_level', $request->grade_level);
        }

        // Filter berdasarkan status registrasi akun rekening (registered / unregistered)
        if ($request->filled('registration_status')) {
            $query->where('registration_status', $request->registration_status);
        }

        // Filter pencarian teks bebas (Nama, NIS, atau Email)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('student_id_number', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Hitung total siswa yang cocok dengan filter
        $totalMembers = $query->count();

        // Tampilkan 20 data teratas diurutkan dari data terbaru yang diinput (ID desc)
        $members = $query->orderBy('id', 'desc')->take(20)->get();

        // Ambil opsi enum untuk dropdown UI
        $majors = Major::cases();
        $grades = GradeLevel::cases();

        return view('admin.members.index', compact('members', 'totalMembers', 'majors', 'grades'));
    }

    /**
     * Menampilkan form input untuk menambahkan siswa baru secara manual.
     * 
     * @return \Illuminate\View\View
     */
    public function create()
    {
        $majors = Major::cases();
        $grades = GradeLevel::cases();

        return view('admin.members.create', compact('majors', 'grades'));
    }

    /**
     * Menyimpan data siswa baru ke dalam database setelah divalidasi ketat.
     * 
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        // Validasi input data siswa baru
        $validated = $request->validate([
            'student_id_number' => ['required', 'string', 'max:30', 'unique:members,student_id_number'],
            'full_name'         => ['required', 'string', 'max:100'],
            'grade_level'       => ['required', 'in:10,11,12,alumni'],
            'class_name'        => ['required', 'string', 'max:30'],
            'major'             => ['required', 'string', 'in:' . implode(',', Major::values())],
            'cohort'            => ['required', 'string', 'max:4'],
            'gender'            => ['required', 'in:male,female'],
            'email'             => ['required', 'email', 'max:100', 'unique:members,email'],
            'phone_number'      => ['nullable', 'string', 'max:20'],
            'address'           => ['nullable', 'string'],
        ], [
            'student_id_number.unique' => 'NIS sudah terdaftar untuk siswa lain.',
            'email.unique'             => 'Email sudah terdaftar untuk siswa lain.',
            'major.in'                 => 'Jurusan tidak valid. Pilih dari 8 jurusan resmi SMKN 1 Bantul.',
        ]);

        // Simpan data ke tabel members
        Member::create($validated);

        return redirect()->route('admin.members.index')->with('success', "Data siswa {$validated['full_name']} berhasil ditambahkan.");
    }

    /**
     * Menampilkan form edit untuk memperbarui informasi data siswa.
     * 
     * @param Member $member
     * @return \Illuminate\View\View
     */
    public function edit(Member $member)
    {
        $majors = Major::cases();
        $grades = GradeLevel::cases();

        return view('admin.members.edit', compact('member', 'majors', 'grades'));
    }

    /**
     * Memperbarui data siswa di database dan menyinkronkan data profil nasabah (Saver) bila sudah terdaftar.
     * 
     * @param Request $request
     * @param Member $member
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, Member $member)
    {
        // Validasi pembaruan dengan mengabaikan ID siswa bersangkutan pada aturan unique
        $validated = $request->validate([
            'student_id_number' => ['required', 'string', 'max:30', 'unique:members,student_id_number,' . $member->id],
            'full_name'         => ['required', 'string', 'max:100'],
            'grade_level'       => ['required', 'in:10,11,12,alumni'],
            'class_name'        => ['required', 'string', 'max:30'],
            'major'             => ['required', 'string', 'in:' . implode(',', Major::values())],
            'cohort'            => ['required', 'string', 'max:4'],
            'gender'            => ['required', 'in:male,female'],
            'email'             => ['required', 'email', 'max:100', 'unique:members,email,' . $member->id],
            'phone_number'      => ['nullable', 'string', 'max:20'],
            'address'           => ['nullable', 'string'],
        ]);

        // Update data pada tabel members
        $member->update($validated);

        // Jika siswa sudah memiliki akun nasabah tabungan (Saver), sinkronkan data identitasnya
        if ($member->saver) {
            $member->saver->update([
                'student_id_number' => $validated['student_id_number'],
                'full_name'         => $validated['full_name'],
                'grade_level'       => $validated['grade_level'],
                'class_name'        => $validated['class_name'],
                'major'             => $validated['major'],
                'cohort'            => $validated['cohort'],
            ]);
        }

        return redirect()->route('admin.members.index')->with('success', "Data siswa {$member->full_name} berhasil diperbarui.");
    }

    /**
     * Menghapus data siswa dengan proteksi audit perbankan:
     * - Siswa yang sudah terdaftar sebagai nasabah / memiliki riwayat tabungan TIDAK BOLEH dihapus permanen.
     * - Statusnya dialihkan menjadi alumni/inactive guna mempertahankan integritas buku besar akuntansi.
     * - Siswa yang belum memiliki rekening tabungan (unregistered) dapat dihapus secara aman.
     * 
     * @param Member $member
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Member $member)
    {
        // Pengecekan integritas data keuangan
        if ($member->registration_status === 'registered' || $member->saver()->exists()) {
            $saver = $member->saver;

            // Nonaktifkan profil nasabah dan hak akses user login
            if ($saver) {
                $saver->update([
                    'status'      => 'inactive',
                    'grade_level' => 'alumni',
                ]);
                if ($saver->user) {
                    $saver->user->update(['status' => 'inactive']);
                }
            }

            // Ubah tingkat siswa menjadi alumni tanpa menghapus baris tabel
            $member->update([
                'grade_level' => 'alumni',
            ]);

            return back()->with('info', "Siswa {$member->full_name} memiliki data keuangan/rekening sehingga tidak dihapus permanen, melainkan statusnya dinonaktifkan (Alumni).");
        }

        // Hapus fisik data hanya jika siswa belum memiliki rekening tabungan
        $member->delete();

        return back()->with('success', 'Data siswa berhasil dihapus.');
    }

    /**
     * Mengunduh berkas template resmi import data siswa (berupa Excel .xlsx atau CSV).
     * 
     * @param Request $request
     * @return StreamedResponse
     */
    public function downloadTemplate(Request $request): StreamedResponse
    {
        $format = strtolower((string) $request->query('format', 'csv'));

        // Unduh format Excel (.xlsx)
        if ($format === 'excel' || $format === 'xlsx') {
            $xlsxContent = $this->memberService->generateTemplateXlsx();
            return response()->streamDownload(function () use ($xlsxContent) {
                echo $xlsxContent;
            }, 'template_siswa_smkn1bantul.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        // Default: Unduh format CSV
        $csvContent = $this->memberService->generateTemplateCsv();

        return response()->streamDownload(function () use ($csvContent) {
            echo $csvContent;
        }, 'template_siswa_smkn1bantul.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Memproses berkas Excel atau CSV yang diunggah oleh admin untuk import data siswa secara massal.
     * 
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function import(Request $request)
    {
        $file = $request->file('import_file') ?? $request->file('csv_file') ?? $request->file('file');

        // Validasi keberadaan file
        if (!$file || !$file->isValid()) {
            return back()->with('error', 'Silakan pilih berkas Excel (.xlsx, .xls) atau CSV (.csv) terlebih dahulu.');
        }

        // Validasi ekstensi berkas
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt', 'xlsx', 'xls'], true)) {
            return back()->with('error', 'Format berkas tidak didukung. Harap unggah berkas Excel (.xlsx, .xls) atau CSV (.csv).');
        }

        // Batas ukuran maksimal file: 10 MB
        if ($file->getSize() > 10 * 1024 * 1024) {
            return back()->with('error', 'Ukuran berkas maksimal 10 MB.');
        }

        try {
            // Panggil service untuk memproses parsing dan import ke database
            $result = $this->memberService->importFile($file->getRealPath());

            $message = "Import selesai! {$result['imported']} siswa berhasil ditambahkan, {$result['skipped']} data dilewati (duplikat/invalid).";

            return back()->with('success', $message);
        } catch (Exception $e) {
            return back()->with('error', 'Gagal import file: ' . $e->getMessage());
        }
    }

    /**
     * Endpoint API pencarian siswa aktif (bukan alumni) untuk autocomplete modal kenaikan kelas.
     * Memungkinkan operator mencari nama siswa yang tinggal kelas sehingga dapat dikecualikan dari proses promosi.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function searchActiveMembers(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 1) {
            return response()->json([]);
        }

        $members = Member::query()
            ->where('grade_level', '!=', 'alumni')
            ->where(function ($query) use ($q) {
                $query->where('full_name', 'like', "%{$q}%")
                      ->orWhere('student_id_number', 'like', "%{$q}%")
                      ->orWhere('class_name', 'like', "%{$q}%");
            })
            ->orderBy('class_name')
            ->orderBy('full_name')
            ->limit(15)
            ->get(['id', 'full_name', 'student_id_number', 'class_name', 'grade_level', 'major']);

        return response()->json($members);
    }

    /**
     * Mengeksekusi proses kenaikan kelas massal (Mass Grade Promotion) seluruh siswa di sekolah.
     * 
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function promoteGrades(Request $request)
    {
        // Validasi daftar ID siswa yang dikecualikan (tinggal kelas)
        $request->validate([
            'excluded_member_ids' => ['nullable', 'array'],
            'excluded_member_ids.*' => ['integer', 'exists:members,id'],
        ]);

        $excludedMemberIds = $request->input('excluded_member_ids', []);

        try {
            // Jalankan logika kenaikan kelas massal di MemberService
            $result = $this->memberService->promoteGrades($excludedMemberIds);

            $excludedInfo = !empty($result['excluded_count']) && $result['excluded_count'] > 0
                ? " ({$result['excluded_count']} siswa tinggal kelas/dikecualikan)"
                : "";

            $message = "Kenaikan kelas massal berhasil diproses! " .
                       "Kelas 10 ke 11: {$result['promoted_to_11']} siswa, " .
                       "Kelas 11 ke 12: {$result['promoted_to_12']} siswa, " .
                       "Kelas 12 ke Alumni: {$result['promoted_to_alumni']} siswa." .
                       $excludedInfo;

            return back()->with('success', $message);
        } catch (Exception $e) {
            return back()->with('error', 'Gagal memproses kenaikan kelas: ' . $e->getMessage());
        }
    }
}
