<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\traits\Notifications;
use App\Models\DeviceToken;
use App\Models\User;
use App\Models\UserPaper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class BnyadmRequstController extends Controller
{
    use Notifications;

    private const NOTIFICATION_TITLE = 'Voo Announcement';

    /**
     * Relations loaded with every request.
     */
    private const RELATIONS = [
        'user:id,name,email,phone',
        'orgnization:id,name,email,phone',
    ];

    public function getBnyadmRequstList(): JsonResponse
    {
        $bnyadm = UserPaper::where('status', 'pending')
            ->with(self::RELATIONS)
            ->get();

        return response()->json([
            'message' => 'Bnyadm requst list retrieved successfully',
            'data' => $bnyadm,
        ]);
    }

    public function getBnyadmRequstDetails($id): JsonResponse
    {
        $bnyadm = UserPaper::with(self::RELATIONS)->find($id);

        if (!$bnyadm) {
            return $this->notFound();
        }

        return response()->json([
            'message' => 'Bnyadm requst details retrieved successfully',
            'data' => $bnyadm,
        ]);
    }

    public function acceptBnyadmRequst($id): JsonResponse
    {
        $bnyadm = UserPaper::find($id);

        if (!$bnyadm) {
            return $this->notFound();
        }

        DB::transaction(function () use ($bnyadm) {
            $bnyadm->update(['status' => 'accepted']);

            User::where('id', $bnyadm->user_id)
                ->update(['orgnization_id' => $bnyadm->orgnization_id]);
        });

        $this->notifyUsers([$bnyadm->user_id], 'Your request has been approved');

        return response()->json([
            'message' => 'Bnyadm requst accepted successfully',
            'data' => $bnyadm,
        ]);
    }

    public function rejectBnyadmRequst($id): JsonResponse
    {
        $bnyadm = UserPaper::find($id);

        if (!$bnyadm) {
            return $this->notFound();
        }

        $bnyadm->update(['status' => 'rejected']);

        $this->notifyUsers([$bnyadm->user_id], 'Your request has been rejected');

        return response()->json([
            'message' => 'Bnyadm requst rejected successfully',
            'data' => $bnyadm,
        ]);
    }

    public function acceptGroup(Request $request): JsonResponse
    {
        $validation = $this->validateIds($request);
        if ($validation->fails()) {
            return response()->json($validation->errors(), 422);
        }

        $papers = UserPaper::whereIn('id', $request->ids)->get();

        DB::transaction(function () use ($papers) {
            foreach ($papers as $paper) {
                $paper->update(['status' => 'accepted']);

                User::where('id', $paper->user_id)
                    ->update(['orgnization_id' => $paper->orgnization_id]);
            }
        });

        $this->notifyUsers(
            $papers->pluck('user_id')->unique()->all(),
            'Your request has been approved'
        );

        return response()->json([
            'message' => 'Bnyadm requst accepted successfully',
        ]);
    }

    public function rejectGroup(Request $request): JsonResponse
    {
        $validation = $this->validateIds($request);
        if ($validation->fails()) {
            return response()->json($validation->errors(), 422);
        }

        $userIds = UserPaper::whereIn('id', $request->ids)
            ->pluck('user_id')
            ->unique()
            ->all();

        UserPaper::whereIn('id', $request->ids)
            ->update(['status' => 'rejected']);

        $this->notifyUsers($userIds, 'Your request has been rejected');

        return response()->json([
            'message' => 'Bnyadm requst rejected successfully',
        ]);
    }

    /**
     * Validate the "ids" array used by the group endpoints.
     */
    private function validateIds(Request $request)
    {
        return Validator::make($request->all(), [
            'ids' => 'required|array',
            'ids.*' => 'exists:user_papers,id',
        ]);
    }

    /**
     * Send a notification to the latest device token of each given user.
     * A notification failure must never break the approve/reject action.
     */
    private function notifyUsers(array $userIds, string $body): void
    {
        if (empty($userIds)) {
            return;
        }

        try {
            $latestTokenIds = DeviceToken::whereIn('user_id', $userIds)
                ->selectRaw('MAX(id) as id')
                ->groupBy('user_id')
                ->pluck('id');

            $tokens = DeviceToken::whereIn('id', $latestTokenIds)
                ->pluck('token')
                ->filter()
                ->values()
                ->all();

            if (!empty($tokens)) {
                $this->sendNotificationToMany($tokens, self::NOTIFICATION_TITLE, $body);
            }
        } catch (Throwable $e) {
            Log::error('Failed to send Bnyadm notification: ' . $e->getMessage());
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'message' => 'Bnyadm requst not found',
        ], 404);
    }
}