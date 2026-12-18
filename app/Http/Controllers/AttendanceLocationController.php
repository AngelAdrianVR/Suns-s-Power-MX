<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceLocation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttendanceLocationController extends Controller
{
    public function store(Request $request)
    {
        $validated = $this->validatePayload($request);

        AttendanceLocation::create($validated);

        return back()->with('success', 'Ubicación creada correctamente.');
    }

    public function update(Request $request, AttendanceLocation $attendanceLocation)
    {
        $validated = $this->validatePayload($request, $attendanceLocation->id);

        $attendanceLocation->update($validated);

        return back()->with('success', 'Ubicación actualizada correctamente.');
    }

    public function destroy(AttendanceLocation $attendanceLocation)
    {
        foreach ([
            'check_in_location_id',
            'check_out_location_id',
            'break_start_location_id',
            'break_end_location_id',
        ] as $column) {
            Attendance::query()
                ->where($column, $attendanceLocation->id)
                ->update([$column => null]);
        }

        $attendanceLocation->delete();

        return back()->with('success', 'Ubicación eliminada correctamente.');
    }

    private function validatePayload(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('attendance_locations', 'name')->ignore($ignoreId),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
