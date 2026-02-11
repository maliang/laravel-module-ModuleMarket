<?php

namespace Modules\ModuleMarket\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;

class BaseController extends Controller
{
    /**
     * 获取当前用户
     */
    protected function getUser(Request $request)
    {
        if (auth()->guard('member')->check()) {
            return auth()->guard('member')->user();
        }

        return $request->user();
    }

    /**
     * 成功响应
     */
    protected function success($data = null, ?string $message = null)
    {
        if (is_string($data)) {
            $message = $data;
            $data = null;
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ]);
    }

    /**
     * 错误响应
     */
    protected function error(string $message, $data = null, int $code = 400)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => $data,
        ], $code);
    }
}
