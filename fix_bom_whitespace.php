<?php
$dir = __DIR__;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
$count = 0;

foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $path = $file->getPathname();
        $content = file_get_contents($path);
        
        // Check for UTF-8 BOM
        $bomFixed = false;
        if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
            $content = substr($content, 3);
            $bomFixed = true;
            echo "Removed BOM: $path\n";
        }
        
        // Check for whitespace before <?php
        $leadingWhitespaceFixed = false;
        if (preg_match('/^\s+<\?php/', $content)) {
            $content = preg_replace('/^\s+<\?php/', '<?php', $content);
            $leadingWhitespaceFixed = true;
            echo "Removed leading whitespace: $path\n";
        }
        
        if ($bomFixed || $leadingWhitespaceFixed) {
            file_put_contents($path, $content);
            $count++;
        }
    }
}

echo "Total files fixed: $count\n";
