<?php

namespace App\Rules;

use App\Models\School;
use Illuminate\Contracts\Validation\Rule;

class SchoolEmail implements Rule
{
    private $schoolId;
    private bool $unavailable = false;

    public function __construct($schoolId)
    {
        $this->schoolId = $schoolId;
    }

    public function passes($attribute, $value)
    {
        $school = is_scalar($this->schoolId)
            ? School::where('is_active', true)->find($this->schoolId)
            : null;
        $domains = $school?->student_email_domains ?? [];
        $this->unavailable = count($domains) === 0;
        if ($this->unavailable || !is_string($value) || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $domain = strtolower(substr(strrchr($value, '@'), 1));
        return in_array($domain, $domains, true);
    }

    public function message()
    {
        return $this->unavailable
            ? 'Student email verification is not available for this school yet. Please contact support.'
            : 'Use a student email address from one of your selected school\'s approved domains.';
    }
}
