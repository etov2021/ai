<?php

return [
    'elements' => [
        'code' => [
            'type' => 'text',
            'options' => [
                'label' => 'Код (латиница, след запис не се променя)',
                'labelClass' => 'form-label',
                'class' => 'form-control',
                'required' => 1,
                'attributes' => ['maxlength' => 40, 'autocomplete' => 'off'],
            ],
        ],
        'name' => [
            'type' => 'text',
            'options' => [
                'label' => 'Име',
                'labelClass' => 'form-label',
                'class' => 'form-control',
                'required' => 1,
                'attributes' => ['maxlength' => 100],
            ],
        ],
        'description' => [
            'type' => 'textarea',
            'options' => [
                'label' => 'Кратко описание: кога да се ползва умението (до 300 знака; вижда се във всяка заявка на агента)',
                'labelClass' => 'form-label',
                'class' => 'form-control',
                'required' => 1,
                'attributes' => ['rows' => 2, 'maxlength' => 300],
            ],
        ],
        'instructions' => [
            'type' => 'textarea',
            'options' => [
                'label' => 'Подробни инструкции (зареждат се само когато агентът поиска умението)',
                'labelClass' => 'form-label',
                'class' => 'form-control',
                'required' => 1,
                'attributes' => ['rows' => 18, 'maxlength' => 20000],
            ],
        ],
        'active' => ['type' => 'checkbox', 'options' => ['label' => 'Активно']],
        'csrf' => ['type' => 'csrf'],
        'btnSave' => ['type' => 'submit', 'options' => ['value' => 'Запазване', 'class' => 'btn btn-primary']],
        'btnApply' => ['type' => 'submit', 'options' => ['value' => 'Прилагане', 'class' => 'btn btn-success']],
        'btnBack' => ['type' => 'submit', 'options' => ['value' => 'Назад', 'class' => 'btn btn-default']],
    ],
];
