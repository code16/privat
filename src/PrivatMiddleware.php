<?php

namespace Code16\Privat;

use Closure;

class PrivatMiddleware
{
    public function handle($request, Closure $next)
    {
        $isPrivatProtected = $this->isPrivatProtected($request);

        if (!$isPrivatProtected && $this->isPrivatUrl($request)) {
            return redirect('/');
        }

        if ($isPrivatProtected && !$this->isPrivatUrl($request)) {
            if ($this->hasWaitingPage()) {
                return redirect('/privat_waiting');
            }

            // Like the auth middleware, only remember a page visit as the intended url: a POST or JSON request
            // (a form posted after the session expired, for instance) can't be replayed with a GET, so we keep
            // the previous page instead
            return redirect()->guest('/privat');
        }

        return $next($request);
    }

    protected function isPrivatUrl($request)
    {
        return $request->is('privat');
    }

    protected function isPrivatProtected($request): bool
    {
        return config('privat.enabled')
            && !session()->has('privat_key')
            && !$this->shouldPassThrough($request);
    }

    protected function hasWaitingPage(): bool
    {
        return !!config('privat.waiting_view');
    }

    protected function shouldPassThrough($request): bool
    {
        if ($this->hasWaitingPage() && $request->is('privat_waiting')) {
            return true;
        }

        if ($this->isLivewireUpdateRoute($request)) {
            return true;
        }

        if (array_any(
            explode(',', config('privat.except.hosts', '')),
            fn($exceptedHost) => $request->getHttpHost() == $exceptedHost
        )) {
            return true;
        }

        foreach (explode(',', config('privat.except.urls', '')) as $exceptedUrl) {
            if ($exceptedUrl !== '/') {
                $exceptedUrl = trim($exceptedUrl, '/');
            }

            if ($request->is($exceptedUrl)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Livewire calls of a page excluded from Privat must go through, and the update route is useless without a
     * component snapshot signed with the app key, which only comes from a page the visitor could open. Livewire
     * names its update route, custom ones included, with a name ending with "livewire.update", whatever its url.
     */
    protected function isLivewireUpdateRoute($request): bool
    {
        return str_ends_with((string) $request->route()?->getName(), 'livewire.update');
    }
}