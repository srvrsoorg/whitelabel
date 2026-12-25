<?php

namespace App\Http\Controllers\Admin\Configuration;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Admin\BasicDetail;

class OtherSettingController extends Controller
{
    /**
     * Display the list of policy settings (Terms, Privacy, Refund).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            $policies = BasicDetail::whereIn('key', [
                'terms_condition', 'privacy_policy', 'refund_policy'
            ])->pluck('value', 'key');

            return response()->json($policies);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Something went wrong. Please try again.'
            ], 500);
        }
    }

    /**
     * Store or update policy settings (Terms, Privacy, Refund).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $request->validate([
            'terms_condition' => 'nullable|string',
            'privacy_policy'  => 'nullable|string',
            'refund_policy'   => 'nullable|string',
        ]);

        try {
            $policies = [
                'terms_condition' => $request->terms_condition,
                'privacy_policy'  => $request->privacy_policy,
                'refund_policy'   => $request->refund_policy,
            ];

            $before = BasicDetail::whereIn('key', array_keys($policies))->pluck('value', 'key')->all();
            foreach ($policies as $key => $value) {
                BasicDetail::updateOrCreate(
                    ['key' => $key],
                    ['value' => $value]
                );
            }
            
            $changes = ActivityLog::changes($before, $policies, ['terms_condition' => 'terms and conditions', 'privacy_policy' => 'privacy policy', 'refund_policy' => 'refund policy']);
            if ($changes !== []) {
                ActivityLog::administrator('Link', 'Update', LogLine::of('Links changed: :changes.', ['changes' => $changes]));
            }

            return response()->json([
                'message' => 'The links are saved.'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Something went wrong. Please try again.'
            ], 500);
        }
    }
}
