<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CityRequest;
use App\Http\Resources\CityResource;
use App\Models\City;
use App\Models\Province;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;

class CityController extends Controller
{
    /**
     * Daftar city
     *
     * Mengembalikan city per halaman (10 data), diurutkan berdasarkan kode.
     * Boleh diakses oleh semua user yang login (`user`, `operator`, dan `admin`).
     */
    #[QueryParameter('page', description: 'Nomor halaman', type: 'int', default: 1)]
    public function index(): AnonymousResourceCollection
    {
        return CityResource::collection(
            City::orderBy('code')->paginate(10)
        );
    }

    /**
     * Daftar city dalam province
     *
     * Mengembalikan city milik satu province per halaman (10 data), diurutkan berdasarkan kode.
     * Boleh diakses oleh semua user yang login (`user`, `operator`, dan `admin`).
     */
    #[QueryParameter('page', description: 'Nomor halaman', type: 'int', default: 1)]
    public function byProvince(Province $province): AnonymousResourceCollection
    {
        return CityResource::collection(
            $province->cities()->orderBy('code')->paginate(10)
        );
    }

    /**
     * Tambah city
     *
     * Hanya untuk `admin` dan `operator`. Kode city harus unik dan province harus aktif.
     */
    public function store(CityRequest $request): JsonResponse
    {
        $city = City::create($request->validated());

        return (new CityResource($city))->response()->setStatusCode(201);
    }

    /**
     * Detail city
     *
     * Mengembalikan satu data city beserta relasi province induknya.
     * Boleh diakses oleh semua user yang login (`user`, `operator`, dan `admin`).
     */
    public function show(City $city): CityResource
    {
        $city->load('province');

        return new CityResource($city);
    }

    /**
     * Ubah city
     *
     * Hanya untuk `admin` dan `operator`. PUT wajib mengirim semua field, PATCH boleh sebagian.
     */
    public function update(CityRequest $request, City $city): CityResource
    {
        $city->update($request->validated());

        return new CityResource($city);
    }

    /**
     * Hapus city
     *
     * Hanya untuk `admin` dan `operator`. Data dihapus secara soft delete.
     * Ditolak 409 jika city masih memiliki district aktif.
     */
    #[Response(
        409,
        'Kota masih memiliki kecamatan aktif',
        type: 'array{message: string}',
    )]
    public function destroy(City $city): HttpResponse
    {
        abort_if($city->districts()->exists(), 409, 'City still has districts.');

        $city->delete();

        return response()->noContent();
    }

    /**
     * Pulihkan city
     *
     * Hanya untuk `admin`. Mengembalikan city yang sudah di-soft-delete jika province induknya masih aktif.
     */
    #[Response(
        404,
        'Data tidak ditemukan atau city tidak sedang terhapus',
        type: 'array{message: string}',
    )]
    #[Response(
        409,
        'Province induk masih terhapus',
        type: 'array{message: string}',
    )]
    public function restore(int $id): CityResource
    {
        $city = City::onlyTrashed()->findOrFail($id);

        abort_if($city->province()->doesntExist(), 409, 'Province is deleted.');

        $city->restore();

        return new CityResource($city);
    }
}
