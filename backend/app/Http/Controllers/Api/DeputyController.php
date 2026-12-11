<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/** Publishers name who may approve content in their absence, and until when. */
class DeputyController extends Controller
{
    public function index(Request $request)
    {
        $this->publisherOnly($request);

        return response()->json(User::query()
            ->whereIn('role', array_diff(User::ROLES, ['super_admin', 'publisher']))
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'approver_until']));
    }

    public function store(Request $request)
    {
        $this->publisherOnly($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'until' => ['required', 'date', 'after:today', 'before:'.now()->addYear()->toDateString()],
        ]);
        $user = User::query()->findOrFail($data['user_id']);
        abort_unless($user->isStaff() && ! in_array($user->role, ['super_admin', 'publisher'], true), 422,
            'Choose a staff member who is not already a publisher.');

        $user->update(['approver_until' => \Illuminate\Support\Carbon::parse($data['until'])->endOfDay()]);

        return response()->json(['message' => $user->name.' can approve until '.$user->approver_until->toFormattedDateString().'.']);
    }

    public function destroy(Request $request, User $user)
    {
        $this->publisherOnly($request);
        $user->update(['approver_until' => null]);

        return response()->json(['message' => 'Approval rights removed.']);
    }

    /** Only a real publisher or an administrator, never a deputy. */
    private function publisherOnly(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'publisher'], true), 403, 'Only a publisher can do this.');
    }
}
