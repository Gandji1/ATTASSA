<?php
return [
    'required'  => 'The :attribute field is required.',
    'email'     => 'The :attribute must be a valid email address.',
    'min'       => ['string' => 'The :attribute must be at least :min characters.','numeric' => 'The :attribute must be at least :min.','file' => 'The :attribute must be at least :min kilobytes.'],
    'max'       => ['string' => 'The :attribute may not be greater than :max characters.','numeric' => 'The :attribute may not be greater than :max.','file' => 'The :attribute may not be greater than :max kilobytes.'],
    'unique'    => 'The :attribute has already been taken.',
    'confirmed' => 'The :attribute confirmation does not match.',
    'url'       => 'The :attribute must be a valid URL.',
    'image'     => 'The :attribute must be an image.',
    'numeric'   => 'The :attribute must be a number.',
    'attributes'=> ['first_name'=>'first name','last_name'=>'last name','email'=>'email address','phone'=>'phone number','password'=>'password'],
];
