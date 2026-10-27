<?php

namespace App\Services;

use App\Models\User;
use PHPUnit\Framework\Assert as PHPUnit;

class FcmFake extends FcmService
{
    /**
     * Daftar rekaman notifikasi yang berhasil dikirim selama testing.
     *
     * @var list<array{user: User, title: string, body: string, data: array}>
     */
    public array $sent = [];

    public function sendToUser(User $user, string $title, string $body, array $data = []): bool
    {
        $this->sent[] = [
            'user' => $user,
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ];

        return true;
    }

    /**
     * Pastikan notifikasi dikirim ke user tertentu, dengan callback pengecekan opsional.
     */
    public function assertSentTo(User $user, ?callable $callback = null): void
    {
        $matches = array_values(array_filter($this->sent, fn ($item) => $item['user']->id === $user->id));
        PHPUnit::assertNotEmpty($matches, "Tidak ada notifikasi FCM yang dikirim ke user ID {$user->id}.");

        if ($callback) {
            $filtered = array_filter($matches, fn ($item) => $callback($item['title'], $item['body'], $item['data']));
            PHPUnit::assertNotEmpty($filtered, "Notifikasi FCM yang dikirim ke user ID {$user->id} tidak cocok dengan kriteria callback.");
        }
    }

    /**
     * Pastikan user tertentu TIDAK menerima notifikasi apa pun.
     */
    public function assertNotSentTo(User $user): void
    {
        $matches = array_filter($this->sent, fn ($item) => $item['user']->id === $user->id);
        PHPUnit::assertEmpty($matches, "User ID {$user->id} seharusnya tidak menerima notifikasi FCM, tetapi ditemukan ".count($matches).' notifikasi.');
    }

    /**
     * Pastikan jumlah total notifikasi yang terkirim sesuai angka yang diharapkan.
     */
    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->sent, "Diharapkan {$count} notifikasi FCM terkirim, tetapi terdapat ".count($this->sent).' notifikasi.');
    }

    /**
     * Pastikan tidak ada satu pun notifikasi yang terkirim.
     */
    public function assertNothingSent(): void
    {
        PHPUnit::assertEmpty($this->sent, 'Diharapkan tidak ada notifikasi FCM yang terkirim, namun terdapat '.count($this->sent).' notifikasi.');
    }
}
