<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MediaUploadPermissionMiddleware
{
    public function __construct(
        private readonly PermissionMiddleware $permissions
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $data = $request->validate([
            'purpose' => ['sometimes', 'string', 'in:site,category,product'],
        ]);

        // Omitting the purpose retains the existing CMS upload behavior.
        $permission = match ($data['purpose'] ?? 'site') {
            'site' => 'site.manage',
            'category' => 'categories.manage',
            'product' => 'products.manage',
        };

        return $this->permissions->handle($request, $next, $permission);
    }
}
