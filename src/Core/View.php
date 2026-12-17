<?php
declare(strict_types=1);

namespace App\Core;

/** PHP-Templates mit Layout. Ausgabe immer über e(). */
final class View
{
    public function __construct(private string $dir = CRMINI_ROOT . '/templates')
    {
    }

    public function render(string $template, array $vars = [], ?string $layout = 'layout'): string
    {
        $content = $this->partial($template, $vars);
        if ($layout === null) {
            return $content;
        }
        // Seitenvorlage für die kontextbezogene Hilfe (E-028)
        return $this->partial($layout, $vars + ['content' => $content, 'helpTemplate' => $template]);
    }

    public function partial(string $template, array $vars = []): string
    {
        if (!preg_match('#^[a-z0-9_/-]+$#', $template)) {
            throw new \InvalidArgumentException('Ungültiges Template');
        }
        $file = $this->dir . '/' . $template . '.php';
        $view = $this;
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string)ob_get_clean();
    }
}
