<?php

namespace App\Actions\Requests;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\RequestStatus;
use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\Template;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateRequest
{
    /**
     * Create a draft request and snapshot the template items into it.
     *
     * @param  array{title: string, message?: ?string, due_date?: ?string, locale?: ?string}  $data
     */
    public function handle(Office $office, Client $client, array $data, ?Template $template = null, ?User $actor = null): DocumentRequest
    {
        return DB::transaction(function () use ($office, $client, $data, $template, $actor) {
            $locale = $data['locale'] ?? $office->default_locale ?? 'ar';

            $request = DocumentRequest::withoutGlobalScope('office')->create([
                'office_id' => $office->id,
                'client_id' => $client->id,
                'template_id' => $template?->id,
                'title' => $data['title'],
                'message' => $data['message'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'status' => RequestStatus::Draft,
                'locale' => $locale,
            ]);

            if ($template) {
                foreach ($template->items()->get() as $index => $item) {
                    $request->items()->create([
                        'source_template_item_id' => $item->id,
                        'title' => $item->localizedTitle($locale),
                        'description' => $item->localizedDescription($locale),
                        'type' => $item->type,
                        'required' => $item->required,
                        'options' => $item->options,
                        'accepted_types' => $item->accepted_types,
                        'max_files' => $item->max_files,
                        'sort_order' => $item->sort_order ?: $index,
                    ]);
                }
            }

            app(LogActivity::class)->handle(
                $office->id,
                $request,
                'user',
                $actor?->id ?? auth()->id(),
                ActivityEvent::RequestCreated,
                ['title' => $request->title],
            );

            return $request;
        });
    }
}
