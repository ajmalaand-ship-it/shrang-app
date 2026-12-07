<?php

return [
    'required' => ':attribute ولیکئ.',
    'required_if' => ':attribute ولیکئ.',
    'email' => 'سم ایمیل ولیکئ.',
    'string' => ':attribute په تورو ولیکئ.',
    'confirmed' => 'د :attribute دواړه ځایونه یو شان نه دي.',
    'unique' => 'دا :attribute مخکې کارول شوی.',
    'min' => [
        'string' => ':attribute لږ تر لږه :min توري غواړي.',
    ],
    'max' => [
        'string' => ':attribute په :max یا تر دې لږو تورو ولیکئ.',
        'file' => ':attribute باید تر :max کیلوبایټو لوی نه وي.',
        'numeric' => ':attribute باید له :max زیات نه وي.',
    ],
    'in' => 'د :attribute لپاره له شته انتخابونو یو وټاکئ.',
    'integer' => ':attribute په پوره عدد ولیکئ.',
    'file' => 'د :attribute لپاره فایل وټاکئ.',
    'image' => 'د :attribute لپاره انځور وټاکئ.',
    'mimes' => 'د :attribute لپاره له دې ډولونو فایل وټاکئ: :values.',
    'mimetypes' => 'د :attribute لپاره له دې ډولونو فایل وټاکئ: :values.',
    'attributes' => [
        'name' => 'نوم',
        'email' => 'ایمیل',
        'password' => 'پاسورډ',
        'language' => 'ژبه',
        'lyrics' => 'شعر',
        'topic' => 'مفکوره',
        'title' => 'نوم',
        'audio' => 'غږ',
        'cover' => 'د سندرې انځور',
        'video' => 'ویډیو',
        'song_length' => 'د سندرې وخت',
        'template' => 'د ریل ډول',
        'creative_direction' => 'د غږ تشریح',
    ],
];
