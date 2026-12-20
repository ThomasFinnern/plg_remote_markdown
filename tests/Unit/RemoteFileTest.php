<?php

namespace Finnern\Plugin\Content\RemoteMarkdown\Tests\Unit;

use Finnern\Plugin\Content\RemoteMarkdown\Helper\RemoteFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * URL handling of RemoteFile. No network access: only checks that fail before a request is made.
 */
final class RemoteFileTest extends TestCase
{
    private RemoteFile $remoteFile;

    protected function setUp(): void
    {
        $this->remoteFile = new RemoteFile();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function rawUrlProvider(): array
    {
        return [
            'blob url'               => [
                'https://github.com/user/repo/blob/main/docs/a.md',
                'https://raw.githubusercontent.com/user/repo/main/docs/a.md',
            ],
            'blob with query, hash'  => [
                'https://github.com/user/repo/blob/main/docs/a.md?plain=1#part',
                'https://raw.githubusercontent.com/user/repo/main/docs/a.md',
            ],
            'www and http'           => [
                'http://www.github.com/user/repo/blob/v1.0/README.md',
                'https://raw.githubusercontent.com/user/repo/v1.0/README.md',
            ],
            'raw url unchanged'      => [
                'https://raw.githubusercontent.com/user/repo/main/a.md',
                'https://raw.githubusercontent.com/user/repo/main/a.md',
            ],
            'github non-blob page'   => [
                'https://github.com/user/repo/raw/refs/heads/master/README.md',
                'https://github.com/user/repo/raw/refs/heads/master/README.md',
            ],
            'other host unchanged'   => ['https://x.org/blob/a.md', 'https://x.org/blob/a.md'],
        ];
    }

    #[DataProvider('rawUrlProvider')]
    public function testToRawUrl(string $url, string $expected): void
    {
        $this->assertSame($expected, $this->remoteFile->toRawUrl($url));
    }

    public function testLimitTimeout(): void
    {
        $this->assertSame(RemoteFile::TIMEOUT_MIN, $this->remoteFile->limitTimeout(0));
        $this->assertSame(RemoteFile::TIMEOUT_MIN, $this->remoteFile->limitTimeout(-5));
        $this->assertSame(10, $this->remoteFile->limitTimeout(10));
        $this->assertSame(RemoteFile::TIMEOUT_MAX, $this->remoteFile->limitTimeout(99));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidUrlProvider(): array
    {
        return [
            'local file'   => ['file:///etc/passwd'],
            'ftp'          => ['ftp://x.org/a.md'],
            'no url'       => ['not a url'],
            'empty'        => [''],
            'space inside' => ['https://exa mple.org/a.md'],
            'no host'      => ['https://'],
        ];
    }

    #[DataProvider('invalidUrlProvider')]
    public function testInvalidUrlIsRejectedWithoutRequest(string $url): void
    {
        $result = $this->remoteFile->fetch($url, 5);

        $this->assertFalse($result['ok']);
        $this->assertFalse($result['notModified']);
        $this->assertSame('PLG_CONTENT_REMOTEMARKDOWN_ERROR_URL', $result['error']);
        $this->assertSame('', $result['markdown']);
    }
}
