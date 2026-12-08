<?php

namespace App\Http\Resources\Students;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'document_type' => $this->document_type,
            'category_label' => match ($this->document_type) {
                'birth_certificate' => 'Birth Certificate',
                'medical_record' => 'Medical Record',
                'previous_transcript' => 'Previous Transcript',
                'identity_document' => 'Identity Document',
                'other' => 'Other',
                default => ucwords(str_replace('_', ' ', (string) $this->document_type)),
            },
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'status' => $this->status,
            'review_note' => $this->review_note,
            'uploaded_by' => $this->whenLoaded('uploader', fn (): array => [
                'id' => $this->uploader->id,
                'name' => $this->uploader->name,
            ]),
            'reviewed_by' => $this->whenLoaded('reviewer', fn (): ?array => $this->reviewer === null ? null : [
                'id' => $this->reviewer->id,
                'name' => $this->reviewer->name,
            ]),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'download_url' => route('student-records.documents.download', $this->id),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
