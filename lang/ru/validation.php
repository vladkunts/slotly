<?php

return [
    'required' => 'Заполните поле «:attribute».',
    'string' => 'Поле «:attribute» должно быть строкой.',
    'integer' => 'Поле «:attribute» должно быть целым числом.',
    'boolean' => 'Некорректное значение поля «:attribute».',
    'array' => 'Некорректное значение поля «:attribute».',
    'in' => 'Выберите значение поля «:attribute» из списка.',
    'date_format' => 'Укажите время в формате ЧЧ:ММ.',
    'max' => ['string' => 'Поле «:attribute» не должно быть длиннее :max символов.'],
    'between' => ['numeric' => 'Значение поля «:attribute» должно быть от :min до :max.'],

    'attributes' => [
        'firstName' => 'имя',
        'lastName' => 'фамилия',
        'phone' => 'телефон',
        'businessName' => 'название бизнеса',
        'format' => 'формат записи',
        'capacity' => 'максимум участников',
        'timezone' => 'часовой пояс',
        'slotId' => 'время',
    ],
];
