<?php

namespace App\Traits;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Trait untuk handle image upload dengan proteksi keamanan ekstra
 */
trait HandlesImageUpload
{
    /**
     * Upload image dengan validasi keamanan ekstra
     * 
     * @param $image File upload dari Livewire/Request
     * @param string $directory Directory tujuan (contoh: 'products', 'users')
     * @param int $maxWidth Max width untuk resize (default: 800)
     * @param int $maxHeight Max height untuk resize (default: 800)
     * @param int $quality Kualitas kompresi (default: 85)
     * @return string Path relatif untuk disimpan di database
     */
    protected function uploadImageSecurely(
        $image, 
        string $directory = 'uploads',
        int $maxWidth = 800,
        int $maxHeight = 800,
        int $quality = 85
    ): string {
        // Generate secure random filename
        $filename = $this->generateSecureFilename($image);
        
        // Path: products/2026/04/filename.jpg (organize by year/month)
        $path = $directory . '/' . now()->format('Y/m') . '/' . $filename;
        
        // Proses dan resize image
        $resizedImage = $this->processImage($image, $maxWidth, $maxHeight, $quality);
        
        // Simpan ke storage
        Storage::disk('public')->put($path, $resizedImage);
        
        return $path;
    }
    
    /**
     * Generate secure filename dengan extension yang valid
     */
    protected function generateSecureFilename($image): string
    {
        $extension = strtolower($image->getClientOriginalExtension());
        
        // Whitelist extension yang diizinkan
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        
        if (!in_array($extension, $allowedExtensions)) {
            $extension = 'jpg'; // Fallback ke jpg
        }
        
        // Generate random filename: 40 karakter random + timestamp
        return Str::random(40) . '_' . time() . '.' . $extension;
    }
    
    /**
     * Process image: resize dan kompres
     */
    protected function processImage($image, int $maxWidth, int $maxHeight, int $quality): string
    {
        $path = $image->getRealPath();
        $info = getimagesize($path);
        
        if (!$info) {
            throw new \Exception('Invalid image file');
        }
        
        list($origWidth, $origHeight, $type) = $info;
        
        // Calculate new dimensions
        $ratio = min($maxWidth / $origWidth, $maxHeight / $origHeight, 1);
        
        if ($ratio >= 1) {
            // Image sudah cukup kecil, hanya kompres
            return file_get_contents($path);
        }
        
        $newWidth = (int)($origWidth * $ratio);
        $newHeight = (int)($origHeight * $ratio);
        
        // Create source image
        $srcImage = $this->createImageFromPath($path, $type);
        
        if (!$srcImage) {
            throw new \Exception('Failed to process image');
        }
        
        // Create destination image
        $dstImage = imagecreatetruecolor($newWidth, $newHeight);
        
        // Preserve transparency untuk PNG
        if ($type == IMAGETYPE_PNG) {
            imagealphablending($dstImage, false);
            imagesavealpha($dstImage, true);
            $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
            imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);
        }
        
        // Resize
        imagecopyresampled(
            $dstImage, $srcImage,
            0, 0, 0, 0,
            $newWidth, $newHeight,
            $origWidth, $origHeight
        );
        
        // Capture output
        ob_start();
        
        switch ($type) {
            case IMAGETYPE_JPEG:
                imagejpeg($dstImage, null, $quality);
                break;
            case IMAGETYPE_PNG:
                $pngQuality = (int) round(9 - ($quality / 11));
                imagepng($dstImage, null, $pngQuality);
                break;
            case IMAGETYPE_WEBP:
                imagewebp($dstImage, null, $quality);
                break;
            default:
                imagejpeg($dstImage, null, $quality);
        }
        
        $result = ob_get_clean();
        
        imagedestroy($srcImage);
        imagedestroy($dstImage);
        
        return $result;
    }
    
    /**
     * Create image resource dari file path
     */
    protected function createImageFromPath(string $path, int $type)
    {
        switch ($type) {
            case IMAGETYPE_JPEG:
                return imagecreatefromjpeg($path);
            case IMAGETYPE_PNG:
                $image = imagecreatefrompng($path);
                imagealphablending($image, true);
                imagesavealpha($image, true);
                return $image;
            case IMAGETYPE_WEBP:
                return imagecreatefromwebp($path);
            default:
                return null;
        }
    }
    
    /**
     * Hapus image dari storage
     */
    protected function deleteImage(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
    
    /**
     * Get full URL untuk image
     */
    protected function getImageUrl(?string $path): ?string
    {
        if (!$path) return null;
        return Storage::disk('public')->url($path);
    }
}
