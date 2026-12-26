<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The sentences for a person are in the person's language: the one the page asks for, else the one
 * the user has saved, else English. Not what the browser sends by itself (Accept-Language): the
 * answers would have another language than the page.
 *
 * All code, the database, the logs and the emails stay English. A sentence is translated here, on
 * its way out, with lang/<language>.json, where the English sentence is the key. One with a name or
 * a number in it is translated where it is made, with __(). An unknown one, such as the answer of a
 * cloud company, stays as it is.
 */
class AnswerInTheUsersLanguage
{
    public const HEADER = 'X-Language';

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->language($request));
        $response = $next($request);

        // response($array) is JSON too, but no JsonResponse.
        if (! app()->isLocale('en') && ($response instanceof JsonResponse || str_contains((string) $response->headers->get('Content-Type'), 'application/json'))) {
            $this->translate($response);
        }

        return $response;
    }

    private function language(Request $request): string
    {
        $languages = config('app.languages');

        return collect([$request->header(self::HEADER), $request->user('sanctum')?->language])
            ->first(fn (mixed $language) => in_array($language, $languages, true), 'en');
    }

    private function translate(Response $response): void
    {
        // As objects: an empty one stays {}.
        $data = json_decode((string) $response->getContent());
        if (! is_object($data)) {
            return;
        }
        $before = json_encode($data);

        $this->errors($data);
        $this->sentence($data, 'message');
        $this->sentence($data, 'error');
        // How far a new server is, and what an upgrade does.
        $this->sentence($data->response ?? null, 'label');
        foreach ((array) ($data->response->steps ?? []) as $step) {
            $this->sentence($step, 'title');
        }
        $this->sentence($data->page->upgrade ?? null, 'message');

        if (json_encode($data) !== $before) {
            $response instanceof JsonResponse ? $response->setData($data) : $response->setContent((string) json_encode($data));
        }
    }

    /** What is wrong with a form. Laravel's "message" is the first of them and how many more there are. */
    private function errors(object $data): void
    {
        if (! is_object($data->errors ?? null)) {
            return;
        }
        $first = null;
        foreach ($data->errors as $field => $sentences) {
            if (! is_array($sentences)) {
                continue;
            }
            $first ??= $sentences[0] ?? null;
            $data->errors->{$field} = array_map(self::in(...), $sentences);
        }
        if (is_string($first) && is_string($data->message ?? null) && str_starts_with($data->message, $first.' ')) {
            $data->message = self::in($first).substr($data->message, strlen($first));
        }
    }

    private function sentence(mixed $of, string $name): void
    {
        if (is_object($of) && is_string($of->{$name} ?? null)) {
            $of->{$name} = self::in($of->{$name});
        }
    }

    private static function in(mixed $sentence): mixed
    {
        $translated = is_string($sentence) && $sentence !== '' ? __($sentence) : $sentence;

        // A single word can be the name of a file in lang/, which is a list.
        return is_string($translated) ? $translated : $sentence;
    }
}
