<?php

class SessionStore
{
    private $file;

    public function __construct($file)
    {
        $this->file = $file;
        $dir = dirname($file);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (!file_exists($file)) {
            $this->write($this->defaultState());
        }
    }

    public function read(): array
    {
        $handle = fopen($this->file, 'r');

        if ($handle === false) {
            throw new RuntimeException('Unable to read session file.');
        }

        flock($handle, LOCK_SH);
        $contents = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        $data = json_decode($contents ?: '', true);

        if (!is_array($data)) {
            return $this->defaultState();
        }

        return array_merge($this->defaultState(), $data);
    }

    public function write(array $state): void
    {
        $handle = fopen($this->file, 'c+');

        if ($handle === false) {
            throw new RuntimeException('Unable to write session file.');
        }

        flock($handle, LOCK_EX);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    public function update(callable $callback): array
    {
        $handle = fopen($this->file, 'c+');

        if ($handle === false) {
            throw new RuntimeException('Unable to update session file.');
        }

        flock($handle, LOCK_EX);
        $contents = stream_get_contents($handle);
        $state = json_decode($contents ?: '', true);

        if (!is_array($state)) {
            $state = $this->defaultState();
        } else {
            $state = array_merge($this->defaultState(), $state);
        }

        $state = $callback($state);

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $state;
    }

    private function defaultState(): array
    {
        return [
            'context_key' => 'color',
            'conversation_id' => null,
            'last_response_id' => null,
            'display_messages' => [],
        ];
    }
}
