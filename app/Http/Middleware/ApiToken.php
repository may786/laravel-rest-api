<?php
namespace App\Http\Middleware;
use Illuminate\Http\Request;
use Closure;
class ApiToken {
    public function handle(Request $request,Closure $next){
        $expected=(string)config('demo.token');
        if($expected===''||!hash_equals($expected,(string)$request->bearerToken())){
            return response()->json(['message'=>'Unauthorized'],401);
        }
        return $next($request);
    }
}
