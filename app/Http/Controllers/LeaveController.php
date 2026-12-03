<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Leave;
use Illuminate\Http\Request;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status');

        $leaves = Leave::with('employee')
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('from_date')
            ->paginate(20)
            ->withQueryString();

        return view('leaves.index', [
            'leaves' => $leaves,
            'status' => $status,
        ]);
    }

    public function create()
    {
        return view('leaves.create', [
            'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
        ]);

        // New leave is always pending — admin approves/rejects it from Edit.
        $data['status'] = 'pending';

        Leave::create($data);

        return redirect()->route('leaves.index')
            ->with('success', 'Leave apply ho gayi.');
    }

    public function show(Leave $leave)
    {
        return redirect()->route('leaves.edit', $leave);
    }

    public function edit(Leave $leave)
    {
        return view('leaves.edit', [
            'leave' => $leave,
            'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Leave $leave)
    {
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
            'status' => 'required|in:pending,approved,rejected',
        ]);

        $leave->update($data);

        return redirect()->route('leaves.index')
            ->with('success', 'Leave update ho gayi.');
    }

    public function destroy(Leave $leave)
    {
        $leave->delete();

        return redirect()->route('leaves.index')
            ->with('success', 'Leave delete ho gayi.');
    }
}
