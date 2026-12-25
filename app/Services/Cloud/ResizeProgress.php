<?php

namespace App\Services\Cloud;

enum ResizeProgress
{
    case BUSY;
    case DONE;

    /** It has its old size and does nothing: the request never arrived. */
    case IDLE;
}
