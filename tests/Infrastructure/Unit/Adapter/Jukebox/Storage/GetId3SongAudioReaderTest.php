<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Jukebox\Storage;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Jukebox\Exception\InvalidJukeboxSongException;
use App\Infrastructure\Adapter\Jukebox\Storage\GetId3SongAudioReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Les MP3 sont fabriqués dans le test, sans fichier binaire versionné : des trames MPEG-1 Layer III
 * silencieuses (128 kbit/s, 44,1 kHz, 417 octets chacune, 1152 échantillons), précédées au besoin
 * d'un tag ID3v2.3. getID3 en tire la durée comme d'un vrai morceau.
 */
final class GetId3SongAudioReaderTest extends TestCase
{
    private const string FRAME_HEADER = "\xFF\xFB\x90\x00";

    private string $path;

    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'jukebox-song-');
        if (false === $path) {
            self::fail('Unable to create a temporary song.');
        }

        $this->path = $path;
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testReadGivesTheDurationOfAnUntaggedMp3(): void
    {
        $this->write($this->frames(100));

        // 100 trames × 1152 échantillons ÷ 44 100 Hz ≈ 2,6 s.
        $audio = $this->reader()->read($this->file());

        self::assertEqualsWithDelta(2610, $audio['msDuration'], 10);
        self::assertNull($audio['title']);
    }

    /**
     * @return iterable<string, array{array<string, string>, string|null}>
     */
    public static function tags(): iterable
    {
        yield 'artist and title' => [['TIT2' => 'Get Wild', 'TPE1' => 'TM Network'], 'TM Network - Get Wild'];
        yield 'title alone' => [['TIT2' => ' Without You '], 'Without You'];
        yield 'artist alone' => [['TPE1' => 'TM Network'], null];
        yield 'blank title' => [['TIT2' => '   ', 'TPE1' => 'TM Network'], null];
    }

    /**
     * @param array<string, string> $frames
     */
    #[DataProvider('tags')]
    public function testReadBuildsTheTitleFromTheTags(array $frames, ?string $expected): void
    {
        $this->write($this->id3v2($frames) . $this->frames(100));

        self::assertSame($expected, $this->reader()->read($this->file())['title']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidContents(): iterable
    {
        yield 'text renamed to .mp3' => ['not an mp3', 'Please upload a valid audio file (MP3).'];
        yield 'frames followed by junk' => [str_repeat(self::FRAME_HEADER . str_repeat("\x00", 413), 3) . str_repeat("\x12", 5000), 'Please upload a valid audio file (MP3).'];
        yield 'a header without audio' => [self::FRAME_HEADER, 'The audio file cannot be read.'];
    }

    #[DataProvider('invalidContents')]
    public function testReadRefusesWhatIsNotAPlayableMp3(string $content, string $message): void
    {
        $this->write($content);

        $this->expectException(InvalidJukeboxSongException::class);
        $this->expectExceptionMessage($message);

        $this->reader()->read($this->file());
    }

    public function testReadRefusesAFileAboveTheBoundBeforeReadingIt(): void
    {
        $this->write($this->frames(10));

        $this->expectException(InvalidJukeboxSongException::class);
        $this->expectExceptionMessage('The audio file must be at most 4169 bytes.');

        new GetId3SongAudioReader(4169)->read($this->file());
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public static function missingFiles(): iterable
    {
        yield 'failed upload' => [false, 4170];
        yield 'empty file' => [true, 0];
    }

    #[DataProvider('missingFiles')]
    public function testReadRefusesAMissingFile(bool $valid, int $size): void
    {
        $file = $this->createStub(FileInterface::class);
        $file->method('isValid')->willReturn($valid);
        $file->method('getSize')->willReturn($size);

        $this->expectException(InvalidJukeboxSongException::class);
        $this->expectExceptionMessage('Please upload an audio file.');

        $this->reader()->read($file);
    }

    private function reader(): GetId3SongAudioReader
    {
        return new GetId3SongAudioReader(10485760);
    }

    private function frames(int $count): string
    {
        return str_repeat(self::FRAME_HEADER . str_repeat("\x00", 413), $count);
    }

    /**
     * @param array<string, string> $frames identifiant de trame texte ID3v2.3 → valeur (ISO-8859-1)
     */
    private function id3v2(array $frames): string
    {
        $body = '';
        foreach ($frames as $id => $value) {
            // Identifiant, taille, deux octets de drapeaux, puis l'encodage (0 : ISO-8859-1) et le texte.
            $body .= $id . pack('N', strlen($value) + 1) . "\x00\x00\x00" . $value;
        }

        $size = strlen($body);
        $syncsafe = chr(($size >> 21) & 0x7F) . chr(($size >> 14) & 0x7F) . chr(($size >> 7) & 0x7F) . chr($size & 0x7F);

        return "ID3\x03\x00\x00" . $syncsafe . $body;
    }

    private function write(string $content): void
    {
        file_put_contents($this->path, $content);
    }

    private function file(): FileInterface
    {
        $file = $this->createStub(FileInterface::class);
        $file->method('isValid')->willReturn(true);
        $file->method('getPathname')->willReturn($this->path);
        $file->method('getSize')->willReturn((int) filesize($this->path));

        return $file;
    }
}
