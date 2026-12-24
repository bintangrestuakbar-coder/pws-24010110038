<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DistrictRequest;
use App\Http\Resources\DistrictResource;
use App\Models\City;
use App\Models\District;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DistrictController extends Controller
{
    /**
     * Display a listing of the districts ordered by code.
     */
    public function index(): AnonymousResourceCollection
    {
        return DistrictResource::collection(
            District::orderBy('code')->paginate(10)
        );
    }

    /**
     * Display a listing of the districts belonging to a city.
     */
    public function byCity(City $city): AnonymousResourceCollection
    {
        return DistrictResource::collection(
            $city->districts()->orderBy('code')->paginate(10)
        );
    }

    /**
     * Store a newly created district in storage.
     */
    public function store(DistrictRequest $request): DistrictResource
    {
        $district = District::create($request->validated());

        return new DistrictResource($district);
    }

    /**
     * Display the specified district along with its city.
     */
    public function show(District $district): DistrictResource
    {
        $district->load('city');

        return new DistrictResource($district);
    }

    /**
     * Update the specified district in storage.
     */
    public function update(DistrictRequest $request, District $district): DistrictResource
    {
        $district->update($request->validated());

        return new DistrictResource($district);
    }

    /**
     * Remove the specified district from storage.
     */
    public function destroy(District $district): Response
    {
        $district->delete();

        return response()->noContent();
    }

    /**
     * Restore a soft-deleted district if its parent city is active.
     */
    public function restore(int $id): DistrictResource
    {
        $district = District::onlyTrashed()->findOrFail($id);

        abort_if($district->city()->doesntExist(), 409, 'City is deleted.');

        $district->restore();

        return new DistrictResource($district);
    }
}
