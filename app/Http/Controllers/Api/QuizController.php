<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Question;
use App\Models\Quiz_attempt;
use App\Models\Study;
use App\Services\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    public function __construct(private readonly GeminiService $gemini) {}

    // -------------------------------------------------------------------------
    // POST /studies/{studyId}/quiz/start
    // Mulai sesi quiz baru. Buat attempt record + kembalikan soal-soalnya.
    // -------------------------------------------------------------------------
    public function start(string $studyId): JsonResponse
    {
        $study = $this->authorizedStudy($studyId);

        if ($study->status !== 'ready') {
            return response()->json([
                'message' => 'Study belum selesai diproses.',
                'status'  => $study->status,
            ], 422);
        }

        $questions = Question::where('study_id', $studyId)
            ->orderBy('order_index')
            ->get(['id', 'question_text', 'order_index']);

        if ($questions->isEmpty()) {
            return response()->json([
                'message' => 'Tidak ada soal untuk study ini.',
            ], 404);
        }

        // Buat attempt baru
        $attempt = Quiz_attempt::create([
            'study_id'   => $studyId,
            'total_score' => 0,
            'started_at'  => now(),
        ]);

        return response()->json([
            'attempt_id' => $attempt->id,
            'study_id'   => $studyId,
            'started_at' => $attempt->started_at,
            'questions'  => $questions,
        ], 201);
    }

    // -------------------------------------------------------------------------
    // POST /studies/{studyId}/quiz/{attemptId}/submit
    // Submit semua jawaban sekaligus, lakukan grading, simpan hasil.
    //
    // Request body:
    // {
    //   "answers": [
    //     { "question_id": "uuid", "answer_text": "jawaban user" },
    //     ...
    //   ]
    // }
    // -------------------------------------------------------------------------
    public function submit(Request $request, string $studyId, string $attemptId): JsonResponse
    {
        $study   = $this->authorizedStudy($studyId);
        $attempt = $this->authorizedAttempt($attemptId, $studyId);

        // Cegah submit ulang
        if ($attempt->submitted_at !== null) {
            return response()->json([
                'message' => 'Quiz ini sudah pernah di-submit.',
            ], 422);
        }

        // Validasi input
        $validated = $request->validate([
            'answers'                  => ['required', 'array', 'min:1'],
            'answers.*.question_id'    => ['required', 'uuid', 'exists:questions,id'],
            'answers.*.answer_text'    => ['required', 'string', 'min:1'],
        ]);

        // Ambil semua soal untuk study ini (untuk validasi & grading)
        $questions = Question::where('study_id', $studyId)
            ->get()
            ->keyBy('id');

        // Pastikan semua question_id yang dikirim memang milik study ini
        foreach ($validated['answers'] as $ans) {
            if (!$questions->has($ans['question_id'])) {
                throw ValidationException::withMessages([
                    'answers' => "question_id {$ans['question_id']} bukan bagian dari study ini.",
                ]);
            }
        }

        // ---- Grading ----
        $answerTexts = array_column($validated['answers'], 'answer_text');

        // Embed semua jawaban user sekaligus (1 API call batch)
        $answerEmbeddings = $this->gemini->batchEmbedTexts($answerTexts);

        $gradedAnswers = [];
        $totalScore    = 0;

        DB::transaction(function () use (
            $validated, $questions, $answerEmbeddings,
            $attempt, $studyId, &$gradedAnswers, &$totalScore
        ) {
            foreach ($validated['answers'] as $idx => $answerInput) {
                $question        = $questions[$answerInput['question_id']];
                $answerEmbedding = $answerEmbeddings[$idx] ?? null;

                // Hitung skor cosine similarity (0–100)
                $score = 0;
                if ($answerEmbedding !== null) {
                    $idealEmbedding = $this->getIdealEmbedding($question->id);
                    if ($idealEmbedding !== null) {
                        $similarity = $this->cosineSimilarity($answerEmbedding, $idealEmbedding);
                        // Cosine similarity range -1..1, normalize ke 0..100
                        $score = (int) round(max(0, $similarity) * 100);
                    }
                }

                // Simpan answer record
                $answer = Answer::create([
                    'attempt_id'  => $attempt->id,
                    'study_id'    => $studyId,
                    'question_id' => $question->id,
                    'answer_text' => $answerInput['answer_text'],
                    'score'       => $score,
                ]);

                // Simpan embedding jawaban user (raw SQL karena pgvector)
                if ($answerEmbedding !== null) {
                    $this->storeAnswerEmbedding($answer->id, $answerEmbedding);
                }

                $totalScore += $score;

                $gradedAnswers[] = [
                    'question_id'    => $question->id,
                    'question_text'  => $question->question_text,
                    'answer_text'    => $answerInput['answer_text'],
                    'ideal_answer'   => $question->ideal_answer,
                    'score'          => $score,
                    'max_score'      => 100,
                ];
            }

            // Hitung rata-rata skor total
            $count      = count($validated['answers']);
            $totalScore = $count > 0 ? (int) round($totalScore / $count) : 0;

            // Update attempt dengan skor & waktu submit
            $attempt->update([
                'total_score'  => $totalScore,
                'submitted_at' => now(),
            ]);
        });

        Log::info('QuizController: attempt submitted', [
            'attempt_id'  => $attempt->id,
            'study_id'    => $studyId,
            'total_score' => $totalScore,
        ]);

        return response()->json([
            'attempt_id'   => $attempt->id,
            'total_score'  => $totalScore,
            'submitted_at' => $attempt->fresh()->submitted_at,
            'answers'      => $gradedAnswers,
        ]);
    }

    // -------------------------------------------------------------------------
    // GET /studies/{studyId}/quiz/{attemptId}/result
    // Ambil hasil attempt yang sudah di-submit.
    // -------------------------------------------------------------------------
    public function result(string $studyId, string $attemptId): JsonResponse
    {
        $this->authorizedStudy($studyId);
        $attempt = $this->authorizedAttempt($attemptId, $studyId);

        if ($attempt->submitted_at === null) {
            return response()->json([
                'message' => 'Quiz belum di-submit.',
            ], 422);
        }

        $answers = Answer::with('question')
            ->where('attempt_id', $attemptId)
            ->get()
            ->map(fn($a) => [
                'question_id'   => $a->question_id,
                'question_text' => $a->question->question_text ?? null,
                'answer_text'   => $a->answer_text,
                'ideal_answer'  => $a->question->ideal_answer ?? null,
                'score'         => $a->score,
                'max_score'     => 100,
            ]);

        return response()->json([
            'attempt_id'   => $attempt->id,
            'study_id'     => $studyId,
            'total_score'  => $attempt->total_score,
            'started_at'   => $attempt->started_at,
            'submitted_at' => $attempt->submitted_at,
            'answers'      => $answers,
        ]);
    }

    // -------------------------------------------------------------------------
    // GET /studies/{studyId}/attempts
    // Daftar semua attempt untuk sebuah study (untuk history page).
    // -------------------------------------------------------------------------
    public function attempts(string $studyId): JsonResponse
    {
        $this->authorizedStudy($studyId);

        $attempts = Quiz_attempt::where('study_id', $studyId)
            ->orderByDesc('created_at')
            ->get(['id', 'total_score', 'started_at', 'submitted_at', 'created_at']);

        return response()->json($attempts);
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Pastikan study ada dan milik user yang sedang login.
     */
    private function authorizedStudy(string $studyId): Study
    {
        return Study::where('id', $studyId)
            ->where('user_id', Auth::id())
            ->firstOrFail();
    }

    /**
     * Pastikan attempt ada dan milik study yang benar.
     */
    private function authorizedAttempt(string $attemptId, string $studyId): Quiz_attempt
    {
        return Quiz_attempt::where('id', $attemptId)
            ->where('study_id', $studyId)
            ->firstOrFail();
    }

    /**
     * Ambil ideal_embedding dari DB sebagai array float.
     * Kolom ideal_embedding disimpan sebagai pgvector, di-cast pakai raw query.
     *
     * @return float[]|null
     */
    private function getIdealEmbedding(string $questionId): ?array
    {
        $row = DB::selectOne(
            'SELECT ideal_embedding::text AS embedding FROM questions WHERE id = ?',
            [$questionId]
        );

        if (!$row || !$row->embedding) {
            return null;
        }

        // pgvector mengembalikan format "[0.1,0.2,...]"
        $cleaned = trim($row->embedding, '[]');
        return array_map('floatval', explode(',', $cleaned));
    }

    /**
     * Hitung cosine similarity antara dua vektor float[].
     * Return nilai antara -1 dan 1.
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        if (count($a) !== count($b) || empty($a)) {
            return 0.0;
        }

        $dot    = 0.0;
        $normA  = 0.0;
        $normB  = 0.0;

        foreach ($a as $i => $val) {
            $dot   += $val * $b[$i];
            $normA += $val * $val;
            $normB += $b[$i] * $b[$i];
        }

        $denom = sqrt($normA) * sqrt($normB);

        return $denom > 0 ? $dot / $denom : 0.0;
    }

    /**
     * Simpan embedding jawaban user ke kolom answer_embedding (pgvector).
     *
     * @param float[] $embedding
     */
    private function storeAnswerEmbedding(string $answerId, array $embedding): void
    {
        $vector = '[' . implode(',', $embedding) . ']';

        DB::statement(
            'UPDATE "answer" SET answer_embedding = ?::vector WHERE id = ?',
            [$vector, $answerId]
        );
    }
}
