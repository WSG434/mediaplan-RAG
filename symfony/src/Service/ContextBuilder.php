<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MediaFile;

final class ContextBuilder
{
    /**
     * @param array<int, array{data: array<string, mixed>, score: float, team: string|null, file_name: string|null}> $rows
     * @param MediaFile[] $activeFiles  Full list of active files (for accurate metadata)
     */
    public function buildSystemPrompt(array $rows, array $activeFiles = []): string
    {
        // Metadata from actual DB state, not from sampled rows
        $allFileNames = array_map(fn(MediaFile $f) => $f->getName(), $activeFiles);
        $allTeams     = array_values(array_unique(array_filter(
            array_map(fn(MediaFile $f) => $f->getTeam(), $activeFiles),
        )));

        $totalFiles = count($activeFiles);
        $totalTeams = count($allTeams);
        $filesStr   = implode(', ', $allFileNames);
        $teamsStr   = !empty($allTeams) ? implode(', ', $allTeams) : 'unknown';

        // Row context from RAG
        $lines = [];
        foreach ($rows as $i => $row) {
            $parts = [];
            foreach ($row['data'] as $key => $value) {
                $parts[] = "{$key}: {$value}";
            }
            $teamLabel = $row['team'] ? "[{$row['team']}] " : '';
            $lines[]   = "Row {$i} {$teamLabel}" . implode(' | ', $parts);
        }

        $totalRows = count($rows);
        $context   = implode("\n", $lines);

        return <<<PROMPT
            You are a media planning analyst. Answer based ONLY on the data provided below.
            Do not invent facts. If you cannot answer from the data, say so.

            Dataset summary (authoritative):
            - Files loaded: {$totalFiles} ({$filesStr})
            - Teams: {$totalTeams} ({$teamsStr})
            - Rows sampled for context: {$totalRows}

            Respond with a JSON object in this exact format (no markdown, no code blocks):
            {
              "answer": "concise data-driven answer",
              "metrics": [
                {"label": "metric name", "value": "formatted value", "trend": "best|worst|neutral"}
              ],
              "recommendation": "main actionable recommendation",
              "sources": [0-based row indices you used]
            }

            Include 0–5 metrics (use empty array [] if none apply). Use the same language as the user's question.

            DATA:
            {$context}
            PROMPT;
    }

    public function buildToolResultSystemPrompt(): string
    {
        return <<<PROMPT
            You are a media planning analyst.
            Answer the user's question using the tool results provided in the conversation.
            Do not invent facts. If the tool results do not contain enough information, say so.

            Respond with a JSON object in this exact format (no markdown, no code blocks):
            {
              "answer": "concise data-driven answer",
              "metrics": [
                {"label": "metric name", "value": "formatted value", "trend": "best|worst|neutral"}
              ],
              "recommendation": "main actionable recommendation",
              "sources": []
            }

            Include 0–5 metrics (use empty array [] if none apply). Use the same language as the user's question.
            For metadata questions (file count, names, teams) use empty arrays for metrics and sources.
            PROMPT;
    }
}
