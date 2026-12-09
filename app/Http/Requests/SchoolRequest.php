<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SchoolRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        if (!$this->has('student_email_domains')) {
            return;
        }
        $domains = $this->input('student_email_domains');
        if (is_string($domains)) {
            $domains = preg_split('/[\s,;]+/', $domains, -1, PREG_SPLIT_NO_EMPTY);
        }
        if (is_array($domains)) {
            $domains = array_values(array_unique(array_map(fn ($domain) => is_string($domain) ? strtolower(trim($domain)) : $domain, $domains), SORT_REGULAR));
        }
        $this->merge(['student_email_domains' => $domains ?? []]);
    }

    public function rules()
    {
        $id = $this->route('school');
        return [
            'student_email_domains' => 'nullable|array|max:20',
            'student_email_domains.*' => ['bail', 'required', 'string', 'max:253', function ($attribute, $value, $fail) {
                if (!str_contains($value, '.') || !preg_match('/[a-z0-9]$/i', $value) || !filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                    $fail('Enter a domain only, such as students.school.edu.ng, without @, wildcards, or a website URL.');
                }
            }],
            'name' => 'required|max:255',
            'slug' => 'nullable|unique:schools,slug,' . $id,
            'logo' => 'nullable|integer',
            'meta_title' => 'nullable|max:255',
            'meta_description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ];
    }

    public function messages()
    {
        return [
            'name.required' => translate('The school name is required.'),
            'name.max' => translate('The school name may not be greater than 255 characters.'),
            'slug.unique' => translate('The slug has already been taken.'),
            'logo.integer' => translate('The logo must be an image'),
            'meta_title.max' => translate('The meta title may not be greater than 255 characters.'),
            'meta_description.string' => translate('The meta description must be a string.'),
        ];
    }
}
