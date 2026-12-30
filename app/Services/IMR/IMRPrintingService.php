<?php

namespace App\Services\IMR;

use App\Models\ImrPrinting;
use App\Services\IMR\Actions\ApproveIMR;
use App\Services\IMR\Actions\CloseIMR;
use App\Services\IMR\Actions\CreateIMR;
use App\Services\IMR\Actions\DeleteIMR;
use App\Services\IMR\Actions\RejectIMR;
use App\Services\IMR\Actions\UpdateIMR;
use App\Services\IMR\Actions\IssueMaterial;

class IMRPrintingService
{
    public function __construct(
        protected CreateIMR $create,
        protected ApproveIMR $approve,
        protected RejectIMR $reject,
        protected CloseIMR $close,
        protected DeleteIMR $delete,
        protected UpdateIMR $update,
        protected IssueMaterial $issue,
    ) {}

    public function create(array $data): ImrPrinting
    {
        return $this->create->handle($data);
    }

    public function approve(
        ImrPrinting $imr,
        array $data
    ): void {
        $this->approve->handle($imr, $data);
    }

    public function reject(
        ImrPrinting $imr
    ): void {
        $this->reject->handle($imr);
    }

    public function close(
        ImrPrinting $imr
    ): void {
        $this->close->handle($imr);
    }

    public function update(
        ImrPrinting $imr
    ): void {
        $this->update->handle($imr);
    }

    public function delete(
        ImrPrinting $imr
    ): void {
        $this->delete->handle($imr);
    }

    public function issue(
    ImrPrinting $imr,
    array $data
    ): void {

        $this->issue->handle($imr,$data);

    }

}