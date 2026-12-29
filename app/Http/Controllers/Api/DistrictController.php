<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DistrictRequest;
use App\Http\Resources\DistrictResource;
use App\Models\City;
use App\Models\District;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;

class DistrictController extends Controller
{
    /**
     * Daftar district
     *
     * Mengembalikan district per halaman (10 data), diurutkan berdasarkan kode.
     * Boleh diakses oleh semua user yang login (`user`, `operator`, dan `admin`).
     */
    #[QueryParameter('page', description: 'Nomor halaman', type: 'int', default: 1)]
    public function index(): AnonymousResourceCollection
    {
        return DistrictResource::collection(
            District::orderBy('code')->paginate(10)
        );
    }

    /**
     * Daftar district dalam city
     *
     * Mengembalikan district milik satu city per halaman (10 data), diurutkan berdasarkan kode.
     * Boleh diakses oleh semua user yang login (`user`, `operator`, dan `admin`).
     */
    #[QueryParameter('page', description: 'Nomor halaman', type: 'int', default: 1)]
    public function byCity(City $city): AnonymousResourceCollection
    {
        return DistrictResource::collection(
            $city->districts()->orderBy('code')->paginate(10)
        );
    }

    /**
     * Tambah district
     *
     * Hanya untuk `admin` dan `operator`. Kode district harus unik dan city harus aktif.
     */
    public function store(DistrictRequest $request): JsonResponse
    {
        $district = District::create($request->validated());

        return (new DistrictResource($district))->response()->setStatusCode(201);
    }

    /**
     * Detail district
     *
     * Mengembalikan satu data district beserta relasi city induknya.
     * Boleh diakses oleh semua user yang login (`user`, `operator`, dan `admin`).
     */
    public function show(District $district): DistrictResource
    {
        $district->load('city');

        return new DistrictResource($district);
    }

    /**
     * Ubah district
     *
     * Hanya untuk `admin` dan `operator`. PUT wajib mengirim semua field, PATCH boleh sebagian.
     */
    public function update(DistrictRequest $request, District $district): DistrictResource
    {
        $district->update($request->validated());

        return new DistrictResource($district);
    }

    /**
     * Hapus district
     *
     * Hanya untuk `admin` dan `operator`. Data dihapus secara soft delete.
     */
    public function destroy(District $district): HttpResponse
    {
        $district->delete();

        return response()->noContent();
    }

    /**
     * Pulihkan district
     *
     * Hanya untuk `admin`. Mengembalikan district yang sudah di-soft-delete jika city induknya masih aktif.
     */
    #[Response(
        404,
        'Data tidak ditemukan atau district tidak sedang terhapus',
        type: 'array{message: string}',
    )]
    #[Response(
        409,
        'City induk masih terhapus',
        type: 'array{message: string}',
    )]
    public function restore(int $id): DistrictResource
    {
        $district = District::onlyTrashed()->findOrFail($id);

        abort_if($district->city()->doesntExist(), 409, 'City is deleted.');

        $district->restore();

        return new DistrictResource($district);
    }
}
