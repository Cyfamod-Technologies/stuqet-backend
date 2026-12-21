<?php

namespace App\Http\Requests;

use App\Rules\Recaptcha;
use App\Rules\SchoolEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

class SellerRegistrationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('school_email'))) {
            $this->merge(['school_email' => strtolower(trim($this->input('school_email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        $rules = [];
        
        $rules['name']          = 'required|string|max:255';
        $rules['l_name']        = 'sometimes|required|string|max:255';
        $rules['email']         = 'required|email|unique:users|max:255';
        $rules['phone']         = 'required|string|max:20';
        $rules['password' ]     = 'required|string|min:6|confirmed';
        $rules['shop_name' ]    = 'required|max:255';
        $rules['address']       = 'required';
        $rules['business_category'] = ['required', Rule::in(['product', 'food', 'service'])];
        $rules['student_status'] = ['required', Rule::in(['student', 'non_student'])];
        $rules['school_id'] = 'nullable|required_if:student_status,student|exists:schools,id';
        $rules['school_email'] = ['bail', 'exclude_unless:student_status,student', 'required', 'email', 'max:255', Rule::unique('users', 'school_email'), new SchoolEmail($this->input('school_id'))];
        $rules['g-recaptcha-response'] = [
                Rule::when(get_setting('google_recaptcha') == 1 && 
                get_setting('recaptcha_seller_register') == 1 , 
                ['required', new Recaptcha()], 
                ['sometimes'])
            ];
        return $rules;
    }

    public function messages()
    {
        return [
            'name.required'         => translate('Name is required'),
            'name.string'           => translate('Name should be string type'),
            'l_name.required'       => translate('Last name is required'),
            'name.max'              => translate('Max 255 characters'),
            'email.required'        => translate('Email is required'),
            'email.email'           => translate('Please type a valid email'),
            'email.unique'          => 'This email is already registered. Log in with your existing account to set up your shop.',
            'email.max'             => translate('Max 255 characters'),
            'password.required'     => translate('Password is required'),
            'password.string'       => translate('Password should be string type'),
            'password.min'          => translate('Min 6 characters'),
            'password.confirmed'    => translate('Confirm password do not matched'),
            'shop_name.required'    => translate('Shop name is required'),
            'shop_name.max'         => translate('Max 255 characters'),
            'address.required'      => translate('Address is required'),
            'business_category.required' => translate('Business category is required'),
            'business_category.in'  => translate('Business category is invalid'),
            'student_status.required' => translate('Student status is required'),
            'school_id.required_if'    => translate('School is required for student sellers'),
            'school_id.exists'         => translate('Selected school is invalid'),
            'school_email.required' => translate('School email is required for student sellers'),
            'school_email.unique' => 'This school email is already linked to another account. Please log in to that account or contact support.',
            'school_email.email' => translate('Please type a valid school email'),
        ];
    }

    public function failedValidation(Validator $validator)
    {
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => $validator->errors()->all(),
                'result' => false,
                'errors' => $validator->errors()->messages(),
            ], 422));
        } else {
            throw (new ValidationException($validator))
                    ->errorBag($this->errorBag)
                    ->redirectTo($this->getRedirectUrl());
        }
    }
}
