# n8n Telegram lead buttons workflow

Файл `n8n_telegram_lead_buttons_workflow.json` — готовый экспорт для n8n, который обрабатывает нажатия кнопок "Лид"/"Спам" под сообщением бота и записывает статус в Google Sheets.

## Импорт и настройка
1. В n8n выберите **Import from File** и укажите `n8n_telegram_lead_buttons_workflow.json`.
2. Подставьте свои учётные данные:
   - В узлах **Telegram Trigger** и **Acknowledge Click** замените `REPLACE_TELEGRAM_CREDENTIAL_ID` на ID сохранённого Telegram-бота.
   - В узле **Append to Google Sheet** замените `REPLACE_GOOGLE_CREDENTIAL_ID` и `REPLACE_SPREADSHEET_ID` на данные сервисного аккаунта и таблицы.
3. При необходимости измените диапазон `Sheet1!A:N` под структуру вашей таблицы.
4. Активируйте воркфлоу.

## Настройка отправки кнопок в Telegram боте
В `lead_form_handler.php` токен и чат ID берутся из переменных окружения `TELEGRAM_BOT_TOKEN` и `TELEGRAM_CHAT_ID` (или из опций `telegram_bot_token` и `telegram_chat_id` в Bitrix). Убедитесь, что они заданы, чтобы уведомления с кнопками "Спам"/"Лид" продолжали отправляться в ваш чат.

## Что записывается в таблицу
| Поле             | Описание                                                     |
|------------------|--------------------------------------------------------------|
| create_date_time | Время клика по кнопке в ISO 8601.                            |
| lid              | ID сообщения в Telegram, где были кнопки.                    |
| client_uuid_id   | Запасное поле (пустое).                                      |
| client_its       | Запасное поле (пустое).                                      |
| emails           | Не заполняется (оставлено для совместимости).                |
| phones           | Телефон из текста сообщения бота.                            |
| emails_md5       | Пусто.                                                       |
| phones_md5       | MD5-хеш телефона.                                            |
| order_status     | `PAID` при клике "Лид", `SPAM` при клике "Спам".            |
| revenue          | 0 (можно заменить на вашу сумму).                            |
| cost             | 0 (можно заменить на вашу сумму).                            |
| source_page      | URL страницы, откуда отправлена заявка (из текста бота).     |
| author           | ФИО из текста бота.                                          |
| callback_raw     | Полный payload Telegram callback для отладки.                |

## Поведение
- Узел **Acknowledge Click** отвечает в Telegram коротким уведомлением "Статус зафиксирован: ...", чтобы убрать индикатор ожидания и подтвердить выбор.
- Узел **Append to Google Sheet** добавляет строку с данными по каждому нажатию на кнопку.
