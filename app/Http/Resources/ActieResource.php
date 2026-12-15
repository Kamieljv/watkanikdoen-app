<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Annotations as OA;

/**
 * @OA\Schema(
 *     schema="ActieResource",
 *     type="object",
 *     title="Actie Resource",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="title", type="string", example="Climate March"),
 *     @OA\Property(property="body", type="string", example="<p>Join us for...</p>"),
 *     @OA\Property(property="externe_link", type="array", @OA\Items(type="string")),
 *     @OA\Property(property="start_date", type="string", format="date", example="2025-12-15"),
 *     @OA\Property(property="start_time", type="string", format="time", example="14:00:00"),
 *     @OA\Property(property="end_date", type="string", format="date", example="2025-12-15"),
 *     @OA\Property(property="end_time", type="string", format="time", example="18:00:00"),
 *     @OA\Property(property="start_end", type="string", example="15 Dec 2025, 14:00-18:00"),
 *     @OA\Property(property="recurrence", type="object", nullable=true, description="Null for one-off acties. For recurring acties the date fields above are the next date.",
 *         @OA\Property(property="frequency", type="string", enum={"daily","weekly","monthly"}),
 *         @OA\Property(property="interval", type="integer", example=2),
 *         @OA\Property(property="weekdays", type="array", @OA\Items(type="string", example="TU")),
 *         @OA\Property(property="month_day", type="integer", nullable=true, example=15),
 *         @OA\Property(property="week_of_month", type="integer", nullable=true, example=1, description="1-4, or -1 for the last week"),
 *         @OA\Property(property="until", type="string", format="date", nullable=true),
 *         @OA\Property(property="rrule", type="string", example="FREQ=MONTHLY;BYDAY=1SA"),
 *         @OA\Property(property="text", type="string", example="Elke eerste zaterdag van de maand")
 *     ),
 *     @OA\Property(property="start_unix", type="integer", example=1734271200),
 *     @OA\Property(property="location_human", type="string", example="Amsterdam Central"),
 *     @OA\Property(
 *         property="geoloc",
 *         type="object",
 *         @OA\Property(property="lat", type="number", format="float", example=52.3791),
 *         @OA\Property(property="lng", type="number", format="float", example=4.9003)
 *     ),
 *     @OA\Property(property="slug", type="string", example="climate-march"),
 *     @OA\Property(property="link", type="string", example="https://example.com/actie/climate-march"),
 *     @OA\Property(property="afgelopen", type="boolean", example=false),
 *     @OA\Property(property="pageviews", type="integer", example=150),
 *     @OA\Property(property="pageviews_text", type="string", example="150"),
 *     @OA\Property(property="organizers", type="array", @OA\Items(ref="#/components/schemas/OrganizerResource")),
 *     @OA\Property(property="categories", type="array", @OA\Items(ref="#/components/schemas/CategoryResource")),
 *     @OA\Property(property="themes", type="array", @OA\Items(ref="#/components/schemas/ThemeResource")),
 *     @OA\Property(property="image", type="object"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 */
class ActieResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Minimal data for index/collection views
        // For recurring acties these are the dates of the next occurrence
        $dates = $this->resource->displayDates();

        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'start_date' => $dates['start_date'],
            'start_time' => $dates['start_time'],
            'end_date' => $dates['end_date'],
            'end_time' => $dates['end_time'],
            'start_end' => $this->start_end,
            'recurrence' => $this->isRecurring() ? [
                'frequency' => $this->recurrence_frequency,
                'interval' => $this->recurrence_interval,
                'weekdays' => $this->recurrence_weekdays,
                'month_day' => $this->recurrence_month_day,
                'week_of_month' => $this->recurrence_week_of_month,
                'until' => $this->recurrence_until,
                'rrule' => $this->recurrenceRule()->toRRule(),
                'text' => $this->recurrence_text,
            ] : null,
            'link' => $this->link,
        ];

        // Full data for single item views
        if ($request->routeIs('api.v1.acties.show')) {
            $data = array_merge($data, [
                'body' => $this->body,
                'externe_link' => $this->externe_link,
                'start_unix' => $this->start_unix,
                'location_human' => $this->location_human,
                'afgelopen' => $this->afgelopen,
                'geoloc' => $this->_geoloc,
                'pageviews' => $this->pageviews,
                'pageviews_text' => $this->pageviews_text,
                'organizers' => $this->whenLoaded('organizers', function () {
                    return $this->organizers->pluck('slug');
                }),
                'categories' => $this->whenLoaded('categories', function () {
                    return $this->categories->pluck('slug');
                }),
                'themes' => $this->whenLoaded('themes', function () {
                    return $this->themes->pluck('slug');
                }),
                'image' => $this->image_url,
                'created_at' => $this->created_at?->toIso8601String(),
                'updated_at' => $this->updated_at?->toIso8601String(),
            ]);
        }

        return $data;
    }
}
