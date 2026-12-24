<?php

namespace App\Services;

use App\Models\TradeInOrder;

class TelegramOrderMessageFormatter
{
    /** @return array{text: string, parse_mode: string, reply_markup: array<string, mixed>, support_version: ?string} */
    public function format(TradeInOrder $order): array
    {
        $webUrl = rtrim((string) config('services.telegram.web_app_url', config('app.url')), '/');
        $receipt = $order->receipt_snapshot;
        if (is_array($receipt)) {
            $text = $this->receiptCaption($order, $receipt, $webUrl);
        } else {
            $lines = [
                'Đơn thu mua: '.$this->escape($order->order_code),
                'Thiết bị: '.$this->escape($order->device_name ?? 'Chưa có tên thiết bị'),
                'Phiên bản: '.$this->escape(implode(' / ', array_filter([$order->storage, $order->color]))),
                'Giá tham khảo PKD: '.number_format($order->quoted_price, 0, ',', '.').' ₫',
            ];
            if ($order->supported_price !== null) {
                $lines[] = 'Giá hỗ trợ: '.number_format($order->supported_price, 0, ',', '.').' ₫';
                $lines[] = 'Người hỗ trợ: '.$this->escape($order->supporter?->name ?? 'Không xác định');
                $lines[] = 'Ghi chú hỗ trợ: '.$this->escape($order->support_note ?: 'Không có');
            }
            $lines[] = 'Trạng thái: '.$this->statusLabel($order->status->value);
            $lines[] = 'Nhân viên tạo: '.$this->escape($order->creator?->name ?? 'Không xác định');
            $lines[] = 'Mở đơn trên Website: '.$this->escape($webUrl.'/trade-in-orders/'.$order->id);
            $text = implode("\n", $lines);
        }

        if ($order->supported_price !== null) {
            $text .= "\n\n🟡 <b>GIÁ HỖ TRỢ</b>\n"
                .'• Giá hỗ trợ: <b>'.$this->number($order->supported_price).'</b>'."\n"
                .'• Người hỗ trợ: '.$this->escape($order->supporter?->name ?? 'Không xác định')."\n"
                .'• Trạng thái: '.$this->escape($this->statusLabel($order->status->value));
            if ($order->support_note) {
                $text .= "\n• Ghi chú: ".$this->escape($order->support_note);
            }
        }

        $text .= "\n\n<a href=\"".$this->escape($webUrl.'/trade-in-orders/'.$order->id).'">Mở đơn trên Website</a>';

        return [
            'text' => $text,
            'parse_mode' => 'HTML',
            'reply_markup' => [
                'inline_keyboard' => [[
                    ['text' => '💰 Hỗ trợ giá', 'callback_data' => 'support_price:'.$order->id],
                ]],
            ],
            'support_version' => $order->supported_price === null ? null : hash('sha256', json_encode([
                $order->supported_price,
                $order->supported_by,
                $order->support_note,
                $order->supported_at?->toISOString(),
                $order->status->value,
            ], JSON_THROW_ON_ERROR)),
        ];
    }

    /** @param array<string, mixed> $receipt */
    private function receiptCaption(TradeInOrder $order, array $receipt, string $webUrl): string
    {
        $name = fn (?string $value): string => $this->escape($value ?: '—');
        $employee = $this->escape($order->creator?->name ?? 'Không xác định');
        $branch = $this->escape((string) ($receipt['branch_name'] ?? '—'));
        $battery = $receipt['battery'] ?? null;
        $lines = [
            '<b>PHIẾU THU MÁY</b>',
            '━━━━━━━━━━━━━━━━━━',
            '',
            '🙍🏼 <b>NHÂN VIÊN PHỤ TRÁCH</b>',
            '<i>'.$employee.' · '.$branch.'</i>',
            '',
            '👤 <b>THÔNG TIN KHÁCH HÀNG</b>',
            '• Họ tên: <b>'.$name($order->customer_name).'</b>',
            '• SĐT: <code>'.$name($order->customer_phone).'</code>',
            '',
            '📱 <b>THÔNG TIN THIẾT BỊ</b>',
            '<b>'.$this->escape($order->device_name ?? 'Chưa chọn máy').'</b>',
            '• Dung lượng: '.$name($order->storage),
            '• Màu sắc: '.$name($order->color),
            '• Nguồn gốc: '.$name((string) ($receipt['source_label'] ?? null)),
            '• IMEI: <code>'.$name($order->imei).'</code>',
            '',
            '💰 <b>THÔNG TIN ĐỊNH GIÁ</b>',
            '• '.$this->escape((string) ($receipt['price_label'] ?? 'Giá tham khảo')).': <b>'.$this->number((int) ($receipt['starting_price'] ?? $order->quoted_price)).'</b>',
            '• Giá thu '.(int) round((float) ($receipt['rate'] ?? 0) * 100).'%: <b>'.$this->number((int) ($receipt['rate_amount'] ?? 0)).'</b>',
            '',
            '🛡 <b>TÌNH TRẠNG / KHẤU TRỪ</b>',
        ];

        $deductions = $receipt['deductions'] ?? [];
        if ($deductions !== []) {
            foreach ($deductions as $item) {
                $lines[] = '🔸 '.$this->escape((string) ($item['label'] ?? 'Khoản trừ')).': <code>-'.$this->number((int) ($item['amount'] ?? 0)).'</code>';
            }
        } else {
            $lines[] = '🟢 Máy bình thường, chưa ghi nhận khoản trừ';
        }
        if ($battery !== null && (int) $battery >= (int) ($receipt['battery_upgrade_threshold'] ?? 90)) {
            $lines[] = '🟢 Pin từ '.(int) ($receipt['battery_upgrade_threshold'] ?? 90).'% trở lên: không trừ';
        }

        $lines[] = '';
        $lines[] = '<b>GIÁ TẠM TÍNH</b>';
        $lines[] = '💵 <b><code>'.$this->number((int) ($receipt['final_price'] ?? 0)).'</code></b>';
        if (! empty($receipt['customer_note'])) {
            $lines[] = '';
            $lines[] = '🔗<b>Ghi chú</b>';
            $lines[] = '<blockquote>'.$this->escape((string) $receipt['customer_note']).'</blockquote>';
        }
        $lines[] = '';
        $lines[] = '<i>Mã đơn: '.$this->escape($order->order_code).'</i>';

        return implode("\n", $lines);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function number(int $value): string
    {
        return number_format($value, 0, ',', '.').' ₫';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Chờ hỗ trợ giá', 'price_supported' => 'Đã hỗ trợ giá',
            'waiting_customer' => 'Chờ phản hồi khách', 'customer_accepted' => 'Khách đồng ý',
            'customer_rejected' => 'Khách từ chối', 'completed' => 'Hoàn tất',
            'cancelled' => 'Đã hủy', default => $status,
        };
    }
}
