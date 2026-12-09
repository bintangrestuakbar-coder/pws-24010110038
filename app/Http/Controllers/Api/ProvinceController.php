<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProvinceRequest;
use App\Http\Resources\ProvinceResource;
use App\Models\Province;

class ProvinceController extends Controller
{
    // Menampilkan semua data provinsi
    public function index()
    {
        return ProvinceResource::collection(
            Province::orderBy('id')->paginate(10)
        );
    }

    // Menambahkan data provinsi
    public function store(ProvinceRequest $request)
    {
        $province = Province::create($request->validated());

        return new ProvinceResource($province);
    }

    // Menampilkan satu data provinsi
    public function show(Province $province)
    {
        return new ProvinceResource($province);
    }

    // Mengubah data provinsi
    public function update(ProvinceRequest $request, Province $province)
    {
        $province->update($request->validated());

        return new ProvinceResource($province);
    }

    // Menghapus data provinsi
    public function destroy(Province $province)
    {
        abort_if($province->cities()->exists(), 409, 'Province still has cities.');

        $province->delete();

        return response()->json([
            'message' => 'Data provinsi berhasil dihapus',
        ]);
    }
}
