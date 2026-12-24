<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CityRequest;
use App\Http\Resources\CityResource;
use App\Models\City;
use App\Models\Province;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CityController extends Controller
{
    /**
     * Display a listing of the cities ordered by code.
     */
    public function index(): AnonymousResourceCollection
    {
        return CityResource::collection(
            City::orderBy('code')->paginate(10)
        );
    }

    /**
     * Display a listing of the cities belonging to a province.
     */
    public function byProvince(Province $province): AnonymousResourceCollection
    {
        return CityResource::collection(
            $province->cities()->orderBy('code')->paginate(10)
        );
    }

    /**
     * Store a newly created city in storage.
     */
    public function store(CityRequest $request): CityResource
    {
        $city = City::create($request->validated());

        return new CityResource($city);
    }

    /**
     * Display the specified city along with its province.
     */
    public function show(City $city): CityResource
    {
        $city->load('province');

        return new CityResource($city);
    }

    /**
     * Update the specified city in storage.
     */
    public function update(CityRequest $request, City $city): CityResource
    {
        $city->update($request->validated());

        return new CityResource($city);
    }

    /**
     * Remove the specified city from storage.
     */
    public function destroy(City $city): Response
    {
        abort_if($city->districts()->exists(), 409, 'City still has districts.');

        $city->delete();

        return response()->noContent();
    }

    /**
     * Restore a soft-deleted city if its parent province is active.
     */
    public function restore(int $id): CityResource
    {
        $city = City::onlyTrashed()->findOrFail($id);

        abort_if($city->province()->doesntExist(), 409, 'Province is deleted.');

        $city->restore();

        return new CityResource($city);
    }
}
