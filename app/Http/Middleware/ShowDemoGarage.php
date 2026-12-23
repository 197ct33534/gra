<?php

namespace App\Http\Middleware;

use App\Support\DemoGarage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ShowDemoGarage
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('garage.preview') && $request->hasSession() && $request->routeIs('public.*', 'journey.demo')) {
            $asked = $request->query('gara');
            $slug = is_string($asked) ? $asked : $request->session()->get('demo_garage');
            $garage = is_string($slug) ? (DemoGarage::all()[$slug] ?? null) : null;

            // Link gửi cho gara mà sai mã thì báo không thấy, đừng hiện tên gara khác.
            abort_if(is_string($asked) && $asked !== '0' && ! $garage, 404);

            if ($garage) {
                $request->session()->put('demo_garage', $slug);
                DemoGarage::apply($slug, $garage);
            } else {
                $request->session()->forget('demo_garage');
            }
        }

        return $next($request);
    }
}
