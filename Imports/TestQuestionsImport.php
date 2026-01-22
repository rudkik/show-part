<?php

namespace App\Imports;

use App\Models\TestQuestion;
use App\Models\TestQuestionVariant;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class TestQuestionsImport implements ToCollection, WithHeadingRow
{
    use Importable;

    public $test;

    public function __construct($test)
    {
        $this->test = $test;
    }

    public function collection(Collection $rows)
    {
        $questionOrder = TestQuestion::query()->where('test_id', $this->test->id)->max('order') + 1;
        $variantOrder = 0;
        $question = null;

        foreach ($rows as $row){
            $isQuestion = !empty($row['vopros']);
            $name_ru = $row['naimenovanie_ru'] ?? '';
            $name_kz = $row['naimenovanie_kk'] ?? $name_ru;
            $type = $row['tip_voprosa_0_vybor_odnogo_iz_radiobutton_1_vybor_neskolkix_iz_checkbox_2_tekstovoe_pole'] ?? TestQuestion::TYPE_RADIO;
            $isRightAnswer = !empty($row['pravilnyi_otvet']);

            if($isQuestion){
                $question = new TestQuestion([
                    'test_id' => $this->test->id,
                    'type' => $type,
                    'order' => $questionOrder
                ]);
                $question->text = $name_ru;
                if($question->save()){
                    $question->setAttributeTranslations('text', ['ru' => $name_ru, 'kz' => $name_kz], true);
                    $variantOrder = TestQuestionVariant::query()->where('question_id', $question->id)->max('order');
                    if(is_null($variantOrder)){ $variantOrder = 0; }
                    $questionOrder++;
                }else{
                    $question = null;
                }
            }elseif(!empty($question)){
                $variant = new TestQuestionVariant([
                    'question_id' => $question->id,
                    'right_answer' => $isRightAnswer ? 1 : 0,
                    'order' => $variantOrder
                ]);
                $variant->text = $name_ru;
                if($variant->save()){
                    $variant->setAttributeTranslations('text', ['ru' => $name_ru, 'kz' => $name_kz], true);
                    $variantOrder++;
                }
            }
        }
    }
}
