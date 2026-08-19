<?php

namespace App\Http\Middleware;

use App\Models\Batch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WorkflowGuard
{
    /**
     * Restrict batch mutation routes: only Administrator is barred from QC/QA actions (P3).
     */
    public function handle(Request $request, Closure $next, string $for = 'mutate'): Response
    {
        $batch = $request->route('batch');
        if ($batch instanceof Batch) {
            if ($batch->status === Batch::STATUS_ON_HOLD && ! $request->isMethod('GET')) {
                abort(409, 'السجل في حالة تعليق — يجب حل السبب أولاً');
            }
        }

        return $next($request);
    }
}
