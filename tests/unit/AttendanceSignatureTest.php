<?php

use App\Libraries\AttendanceSignature;
use CodeIgniter\Test\CIUnitTestCase;

final class AttendanceSignatureTest extends CIUnitTestCase
{
    private function png(bool $draw = true, int $width = 640, int $height = 240, bool $transparent = false): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($transparent) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $background = imagecolorallocatealpha($image, 0, 0, 0, 127);
        } else {
            $background = imagecolorallocate($image, 255, 255, 255);
        }
        imagefill($image, 0, 0, $background);
        if ($draw) {
            $ink = imagecolorallocate($image, 20, 35, 45);
            imagesetthickness($image, 4);
            imageline($image, 25, 90, min(190, $width - 5), 25, $ink);
            imageline($image, 80, 30, min(280, $width - 5), min(150, $height - 5), $ink);
        }
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        return 'data:image/png;base64,' . base64_encode($bytes);
    }

    public function testDrawnPngIsDecodedAndNormalized(): void
    {
        $decoded = AttendanceSignature::png($this->png());
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $decoded);
        $size = getimagesizefromstring($decoded);
        $this->assertSame(640, $size[0]);
        $this->assertSame(240, $size[1]);
        $this->assertSame(IMAGETYPE_PNG, $size[2]);
        $this->assertLessThanOrEqual(AttendanceSignature::MAX_BYTES, strlen($decoded));
    }

    public function testEmptyWhiteCanvasCannotBeSigned(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSignature::png($this->png(false));
    }

    public function testTransparentBlackCanvasIsNotVisibleInk(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSignature::png($this->png(false, 640, 240, true));
    }

    public function testMalformedOrUnsupportedInputIsRejected(): void
    {
        foreach ([null, [], '', 'data:image/svg+xml;base64,' . base64_encode('<svg/>'), 'data:image/png;base64,not*base64', 'data:image/png;base64,' . base64_encode('not a PNG')] as $input) {
            try {
                AttendanceSignature::png($input);
                $this->fail('Invalid signature input was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function testExcessivelyLargePayloadIsRejectedBeforeDecode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSignature::png('data:image/png;base64,' . str_repeat('A', 225001));
    }

    public function testTinyImageCannotStandInForADrawnSignature(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSignature::png($this->png(false, 8, 8));
    }

    public function testOversizedDimensionsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSignature::png($this->png(true, 1025, 240));
    }
}
