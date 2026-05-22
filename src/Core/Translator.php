<?php

namespace App\Core;

class Translator
{
    private static string $locale = 'en';
    private static array $translations = [];
    private static array $fallbackTranslations = [];

    public static function init()
    {
        // 1. Check Session
        if (isset($_SESSION['lang'])) {
            self::$locale = $_SESSION['lang'];
        } 
        // 2. Check Browser
        elseif (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $browserLang = substr($_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2);
            if (in_array($browserLang, ['en', 'it'])) { // Whitelist supported
                self::$locale = $browserLang;
            }
        }

        self::loadTranslations(self::$locale);
    }

    private static function loadTranslations(string $lang)
    {
        $file = __DIR__ . '/../../lang/' . $lang . '.php';
        if (file_exists($file)) {
            self::$translations = require $file;
        }

        // Load fallback (English) if current is not English
        if ($lang !== 'en') {
            $fallbackFile = __DIR__ . '/../../lang/en.php';
            if (file_exists($fallbackFile)) {
                self::$fallbackTranslations = require $fallbackFile;
            }
        }
    }

    public static function get(string $key, array $params = []): string
    {
        $keys = explode('.', $key);
        $value = self::$translations;
        
        // Try finding in current language
        foreach ($keys as $segment) {
            if (isset($value[$segment])) {
                $value = $value[$segment];
            } else {
                $value = null;
                break;
            }
        }

        // Fallback
        if ($value === null && self::$locale !== 'en') {
            $value = self::$fallbackTranslations;
            foreach ($keys as $segment) {
                if (isset($value[$segment])) {
                    $value = $value[$segment];
                } else {
                    $value = null;
                    break;
                }
            }
        }

        if ($value === null || !is_string($value)) {
            return $key; // Return key if not found
        }

        // Replace replacements :param
        foreach ($params as $pKey => $pVal) {
            $value = str_replace(':' . $pKey, $pVal, $value);
        }

        return $value;
    }

    public static function setLocale(string $lang)
    {
        self::$locale = $lang;
        if(session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['lang'] = $lang;
        }
        self::loadTranslations($lang);
    }
    
    public static function getLocale(): string {
        return self::$locale;
    }
}
