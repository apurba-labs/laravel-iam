<?php

namespace ApurbaLabs\IAM\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use ApurbaLabs\IAM\Models\Scope;
use Illuminate\Validation\Rule;

class ScopeController extends Controller
{
    public function index()
    {
        return response()->json(
            Scope::orderBy('type')
                ->orderBy('value')
                ->get()
        );
    }

    public function show(Scope $scope)
    {
        return response()->json($scope);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|string|max:255',
            'value' => [
                'required',
                'string',
                'max:255',
                Rule::unique('iam_scopes')
                    ->where(fn ($q) => $q->where('type', $request->type)),
            ],
        ]);

        $scope = Scope::create($data);

        return response()->json($scope, 201);
    }

    public function update(Request $request, Scope $scope)
    {
        $data = $request->validate([
            'type' => 'required|string|max:255',
            'value' => [
                'required',
                'string',
                'max:255',
                Rule::unique('iam_scopes')
                    ->where(fn ($q) => $q->where('type', $request->type)),
            ],
        ]);

        $scope->update($data);

        return response()->json(
            $scope->refresh()
        );
    }

    public function destroy(Scope $scope)
    {
        $scope->delete();

        return response()->json([
            'message' => 'Scope deleted successfully.',
        ]);
    }
}