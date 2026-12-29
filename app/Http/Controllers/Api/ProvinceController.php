<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProvinceRequest;
use App\Http\Resources\ProvinceResource;
use App\Models\Province;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response;

class ProvinceController extends Controller
{
    /**
     * Daftar province
     *
     * Mengembalikan province per halaman (10 data), diurutkan berdasarkan id.
     */
    #[QueryParameter('page', description: 'Nomor halaman', type: 'int', default: 1)]
    public function index()
    {
        return ProvinceResource::collection(Province::orderBy('id')->paginate(10));
    }

    /**
     * Tambah province
     *
     * Hanya untuk admin. Kode province harus unik.
     */
    public function store(ProvinceRequest $request)
    {
        $province = Province::create($request->validated());

        return (new ProvinceResource($province))->response()->setStatusCode(201);
    }

    /**
     * Detail province
     */
    public function show(Province $province)
    {
        return new ProvinceResource($province);
    }

    /**
     * Ubah province
     *
     * Hanya untuk admin. PUT wajib mengirim semua field, PATCH boleh sebagian.
     */
    public function update(ProvinceRequest $request, Province $province)
    {
        $province->update($request->validated());

        return new ProvinceResource($province);
    }

    /**
     * Hapus province
     *
     * Hanya untuk admin. Data tidak benar-benar dihapus (soft delete).
     * Ditolak 409 jika province masih memiliki city.
     */
    #[Response(
        409,
        'Provinsi masih memiliki kota aktif',
        type: 'array{message: string}',
    )]
    public function destroy(Province $province)
    {
        abort_if($province->cities()->exists(), 409, 'Province still has cities.');

        $province->delete();

        return response()->noContent();
    }
}
