<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class GeneralController extends ApiController
{
    public function message(Request $request)
    {
        $data = $this->validate($request->all(), ['user_id' => 'required|integer', 'text' => 'present|string']);

        return ['reply' => 'Recebi: '.$data['text']];
    }
}
