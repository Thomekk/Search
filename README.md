# Search
Поисковик ресурсов

Модульная структура файлов:
project/
│
├── .env              # Реальные данные MySQL и Redis
│
├── config/           # Скрытая директория
│   ├── config.php
│   ├── db.php        # Подключение к env
│   └── redis.php     # Подключение к env
│
├── functions/        # Скрытая директория функций
│   └── function_index.php   # Функции поисковика i.html
│
├── database/
│   └── mysql.sql     # SQL запросы на создание таблиц
│
└── public_html/      # Публичная директория сайта
    ├── i.html        # Главная страница поисковика
    ├── search.php
    └── .htaccess
