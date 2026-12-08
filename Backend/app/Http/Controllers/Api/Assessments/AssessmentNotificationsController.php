<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Message;
use App\Models\User;
use App\Notifications\AssessmentWorkflowNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class AssessmentNotificationsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $filters = $request->validate([
            'unread_only' => ['sometimes', 'boolean'],
            'source' => ['sometimes', Rule::in(['assignment', 'assessment', 'attendance', 'announcement', 'message'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $user->notifications()->latest();

        if (! empty($filters['unread_only'])) {
            $query->whereNull('read_at');
        }

        if (isset($filters['source'])) {
            match ($filters['source']) {
                'assignment' => $query->where('data', 'like', '%"assignment_%'),
                'assessment' => $query->where(function ($subQuery): void {
                    $subQuery->where('type', AssessmentWorkflowNotification::class)
                        ->orWhere('data', 'like', '%"assessment_id"%');
                }),
                'attendance' => $query->where('data', 'like', '%"attendance_%'),
                'announcement' => $query->where('data', 'like', '%"announcement_published"%'),
                'message' => $query->where('data', 'like', '%"new_message"%'),
                default => null,
            };
        }

        $page = $query->paginate($filters['per_page'] ?? 25);
        $collection = $page->getCollection();
        $context = $this->resolveSourceSenders($collection, $user);

        $page->setCollection(
            $collection->map(fn (DatabaseNotification $notification): array => $this->formatNotification($notification, $context)),
        );

        return response()->json([
            'data' => $page->toArray(),
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $record = $user->notifications()->whereKey($notification)->firstOrFail();
        $record->markAsRead();

        return response()->json([
            'message' => 'Notification marked as read.',
            'unread_notifications' => $user->unreadNotifications()->count(),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $user->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'message' => 'All notifications marked as read.',
            'unread_notifications' => 0,
        ]);
    }

    /**
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return array{messages: array<int, string>, announcements: array<int, string>, assignments: array<int, string>}
     */
    private function resolveSourceSenders($notifications, User $user): array
    {
        $messageIds = [];
        $announcementIds = [];
        $assignmentIds = [];

        foreach ($notifications as $notification) {
            $data = is_array($notification->data) ? $notification->data : [];
            $event = (string) ($data['event'] ?? '');
            $relatedId = isset($data['related_id']) ? (int) $data['related_id'] : 0;

            if ($relatedId <= 0 || ! empty($data['sender_name'])) {
                continue;
            }

            if ($event === 'new_message') {
                $messageIds[] = $relatedId;
            } elseif ($event === 'announcement_published') {
                $announcementIds[] = $relatedId;
            } elseif (in_array($event, ['assignment_published', 'assignment_graded'], true)) {
                $assignmentIds[] = $relatedId;
            }
        }

        $messages = $messageIds === [] ? [] : Message::query()
            ->whereIn('id', array_unique($messageIds))
            ->where(fn ($query) => $query->where('recipient_id', $user->id)->orWhere('sender_id', $user->id))
            ->with('sender:id,name')
            ->get()
            ->mapWithKeys(fn (Message $message): array => $message->sender?->name ? [(int) $message->id => $message->sender->name] : [])
            ->all();

        $announcements = $announcementIds === [] ? [] : Announcement::query()
            ->whereIn('id', array_unique($announcementIds))
            ->with('author:id,name')
            ->get()
            ->mapWithKeys(fn (Announcement $announcement): array => $announcement->author?->name ? [(int) $announcement->id => $announcement->author->name] : [])
            ->all();

        $assignments = $assignmentIds === [] ? [] : Assignment::query()
            ->whereIn('id', array_unique($assignmentIds))
            ->with('creator:id,name')
            ->get()
            ->mapWithKeys(fn (Assignment $assignment): array => $assignment->creator?->name ? [(int) $assignment->id => $assignment->creator->name] : [])
            ->all();

        return [
            'messages' => $messages,
            'announcements' => $announcements,
            'assignments' => $assignments,
        ];
    }

    /**
     * @param  array{messages: array<int, string>, announcements: array<int, string>, assignments: array<int, string>}  $context
     * @return array<string, mixed>
     */
    private function formatNotification(DatabaseNotification $notification, array $context): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $event = (string) ($data['event'] ?? '');
        $relatedId = isset($data['related_id']) ? (int) $data['related_id'] : 0;

        [$source, $sourceLabel] = $this->classifySource($notification, $data, $event);

        $senderName = is_string($data['sender_name'] ?? null) && $data['sender_name'] !== ''
            ? $data['sender_name']
            : match ($source) {
                'message' => $context['messages'][$relatedId] ?? null,
                'announcement' => $context['announcements'][$relatedId] ?? null,
                'assignment' => $context['assignments'][$relatedId] ?? null,
                default => null,
            };

        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'source' => $source,
            'source_label' => $sourceLabel,
            'sender_name' => $senderName,
            'data' => $data,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string}
     */
    private function classifySource(DatabaseNotification $notification, array $data, string $event): array
    {
        $explicitSource = is_string($data['source'] ?? null) ? strtolower($data['source']) : '';

        if ($explicitSource === 'assignment' || str_starts_with($event, 'assignment_')) {
            return ['assignment', 'Assignment'];
        }
        if (
            $explicitSource === 'assessment'
            || $notification->type === AssessmentWorkflowNotification::class
            || isset($data['assessment_id'])
            || in_array($event, [
                'results_submitted',
                'results_approved',
                'results_rejected',
                'results_published',
                'mark_correction_requested',
                'mark_correction_approved',
                'mark_correction_rejected',
            ], true)
        ) {
            return ['assessment', 'Assessment'];
        }
        if ($explicitSource === 'attendance' || str_starts_with($event, 'attendance_')) {
            return ['attendance', 'Attendance'];
        }
        if ($explicitSource === 'announcement' || $event === 'announcement_published') {
            return ['announcement', 'Announcement'];
        }
        if ($explicitSource === 'message' || $event === 'new_message') {
            return ['message', 'Message'];
        }

        return ['system', 'System'];
    }
}
